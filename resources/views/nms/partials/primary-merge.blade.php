{{--
    Primary-first NMS data, shared by the NMS dashboard, regions, region-detail
    and warehouses pages.

    - Warehouse lists from the primary NMS (external-apis.nms_primary_base,
      cwcnms.in:82) and the old NMS are combined. A warehouse_id present in both
      shows both: its device / camera / client counts are added together (see
      combine()) — but only when the old NMS has it active; if the old copy is
      inactive, only the primary's data is shown. Warehouses in only one NMS
      are kept as-is.
    - Device counts (total / online / offline / uptime) leave out Embedded PCs.
    - Camera and CPE-client totals are the old API's aggregates plus the
      primary NMS's numbers. Offline alerts come from both NMSes.

    Usage:  @include('nms.partials.primary-merge')
            const d = await NmsMerge.load(NMS, { alerts: true });
            const list = await NmsMerge.warehouses(NMS);
--}}
<script>
window.NmsMerge = (function () {
    const PRIMARY = @json(rtrim(config('external-apis.nms_primary_base', 'https://cwcnms.in:82/api/nms/v1'), '/'));

    const n      = v => Number(v) || 0;
    const pctOf  = (a, b) => b > 0 ? Math.round(a / b * 1000) / 10 : 0;
    const arr    = j => Array.isArray(j && j.data) ? j.data : [];
    const isEpc  = t => ['embedded pc', 'epc'].includes(String(t || '').toLowerCase());
    // Device counts exclude Embedded PC
    const devTot = w => n(w.nvr_total)  + n(w.bts_total)  + n(w.ws_total);
    const devOn  = w => n(w.nvr_online) + n(w.bts_online) + n(w.ws_online);

    async function getJson(url, ms) {
        const ctl = new AbortController();
        const t = setTimeout(() => ctl.abort(), ms);
        try {
            const r = await fetch(url, { signal: ctl.signal, headers: { Accept: 'application/json' } });
            return r.ok ? await r.json() : null;
        } catch (e) {
            console.warn('[NMS] request failed:', url, e);
            return null;
        } finally { clearTimeout(t); }
    }

    // One warehouse present in both NMSes → one row carrying both sets of data:
    // device / camera / client counts are added, "..._at" timestamps take the
    // latest, other fields come from the primary (old NMS fills blanks). Status is
    // recomputed from the combined NVR counts (same rule as warehouse-detail).
    const isCount = k => /_(total|online|offline|clients)$/.test(k) || /^(total|online|offline)_cameras$/.test(k);
    function combine(p, o) {
        const out = Object.assign({}, o);
        Object.keys(p).forEach(k => { if (p[k] != null && p[k] !== '') out[k] = p[k]; });
        new Set(Object.keys(p).concat(Object.keys(o))).forEach(k => {
            const a = p[k], b = o[k];
            if (isCount(k) && (typeof a === 'number' || typeof b === 'number')) out[k] = n(a) + n(b);
            else if (/_at$/.test(k) && a && b) out[k] = new Date(a) >= new Date(b) ? a : b;
        });
        if (out.is_active != null) out.is_active = !!(p.is_active || o.is_active);
        const nT = n(out.nvr_total), nOn = n(out.nvr_online);
        if (nT > 0) out.status = nOn / nT >= .8 ? 'Healthy' : nOn > 0 ? 'Partial' : 'Down';
        out._sources = ['primary', 'old'];
        return out;
    }

    // Old-NMS warehouse marked inactive (is_active false / 0). A missing flag counts as active.
    const isInactive = w => { const v = w && w.is_active; return v === false || v === 0 || v === '0' || String(v).toLowerCase() === 'false'; };

    // In both NMSes: old copy active → combine both; old copy inactive → primary only.
    function mergeLists(prim, old) {
        const primById = new Map(prim.map(w => [String(w.warehouse_id), w]));
        let both = 0, primOnly = 0;
        const merged = old.map(w => {
            const p = primById.get(String(w.warehouse_id));
            if (!p) return w;
            if (isInactive(w)) { primOnly++; return p; }
            both++;
            return combine(p, w);
        });
        const oldIds = new Set(old.map(w => String(w.warehouse_id)));
        prim.forEach(w => { if (!oldIds.has(String(w.warehouse_id))) merged.push(w); });
        console.info('[NMS] warehouses: primary ' + prim.length + ', old ' + old.length + ', combined (old active) ' + both
            + ', primary only (old inactive) ' + primOnly + ', merged ' + merged.length);
        return merged;
    }

    async function fetchLists(oldBase) {
        const [p, o] = await Promise.all([
            getJson(PRIMARY + '/warehouses', 10000),
            getJson(oldBase + '/warehouses', 30000),
        ]);
        return { prim: arr(p), old: arr(o) };
    }

    // Merged warehouse list only.
    async function warehouses(oldBase) {
        const { prim, old } = await fetchLists(oldBase);
        const merged = mergeLists(prim, old);
        if (!merged.length) throw new Error('No warehouse data from either NMS');
        return merged;
    }

    // Everything a dashboard needs: warehouses, summary, regions, types, offline alerts.
    async function load(oldBase, opts = {}) {
        const [lists, oS, oR, oA, pA] = await Promise.all([
            fetchLists(oldBase),
            getJson(oldBase + '/summary', 30000),
            getJson(oldBase + '/regions', 30000),
            opts.alerts ? getJson(oldBase + '/alerts/offline?limit=500', 30000) : null,
            opts.alerts ? getJson(PRIMARY + '/alerts/offline?limit=500', 10000) : null,
        ]);
        const { prim, old } = lists;
        const merged = mergeLists(prim, old);
        if (!merged.length) throw new Error('No warehouse data from either NMS');

        // Camera / CPE-client totals: the old API's aggregates already include every
        // old-NMS warehouse, so the primary NMS's numbers are added on top (for
        // warehouses in both NMSes with an active old copy this shows both sets).
        // Where the old copy is inactive only the primary's numbers count, so the
        // old copy's numbers are taken back out of the old aggregates.
        const oldById = new Map(old.map(w => [String(w.warehouse_id), w]));
        const dropOld = new Set(prim.filter(p => isInactive(oldById.get(String(p.warehouse_id)))).map(p => String(p.warehouse_id)));
        const regKey  = w => String(w.region_id ?? (w.region_name || '').trim().toLowerCase());
        let dCam = 0, dCamOn = 0, dCli = 0;
        const regCam = new Map();
        const addReg = (k, c, o) => { const x = regCam.get(k) || { c: 0, o: 0 }; x.c += c; x.o += o; regCam.set(k, x); };
        prim.forEach(p => {
            const o = dropOld.has(String(p.warehouse_id)) ? oldById.get(String(p.warehouse_id)) : null;
            dCam   += n(p.total_cameras)  - n(o && o.total_cameras);
            dCamOn += n(p.online_cameras) - n(o && o.online_cameras);
            dCli   += n(p.bts_clients)    - n(o && o.bts_clients);
            addReg(regKey(p), n(p.total_cameras), n(p.online_cameras));
            if (o) addReg(regKey(o), -n(o.total_cameras), -n(o.online_cameras));
        });

        // Device counts per region from the merged list (no Embedded PC)
        const byReg = new Map();
        merged.forEach(w => {
            const k = regKey(w);
            const g = byReg.get(k) || { region_id: w.region_id, region_name: w.region_name, wh: 0, tot: 0, on: 0, cam: 0, camOn: 0 };
            g.wh++; g.tot += devTot(w); g.on += devOn(w);
            g.cam += n(w.total_cameras); g.camOn += n(w.online_cameras);
            byReg.set(k, g);
        });

        const regions = [];
        const seen = new Set();
        arr(oR).forEach(r => {
            const k = regKey(r);
            seen.add(k);
            const g = byReg.get(k) || { wh: 0, tot: 0, on: 0 };
            const c = regCam.get(k) || { c: 0, o: 0 };
            const cam = n(r.total_cameras) + c.c, camOn = n(r.online_cameras) + c.o;
            regions.push(Object.assign({}, r, {
                total_warehouses: g.wh, total_devices: g.tot, online_devices: g.on,
                offline_devices: g.tot - g.on, uptime_pct: pctOf(g.on, g.tot),
                total_cameras: cam, online_cameras: camOn, camera_coverage_pct: pctOf(camOn, cam),
            }));
        });
        byReg.forEach((g, k) => {           // regions that exist only in the primary NMS
            if (seen.has(k)) return;
            regions.push({
                region_id: g.region_id, region_name: g.region_name,
                total_warehouses: g.wh, total_devices: g.tot, online_devices: g.on,
                offline_devices: g.tot - g.on, uptime_pct: pctOf(g.on, g.tot),
                total_cameras: g.cam, online_cameras: g.camOn, camera_coverage_pct: pctOf(g.camOn, g.cam),
            });
        });

        const sumK = k => merged.reduce((a, w) => a + n(w[k]), 0);
        const type = (label, p) => {
            const t = sumK(p + '_total'), o = sumK(p + '_online');
            return { type: label, total: t, online: o, offline: t - o, uptime_pct: pctOf(o, t) };
        };
        const types = [type('NVR', 'nvr'), type('BTS', 'bts'), type('Workstation', 'ws')];

        const s = (oS && oS.data) || {};
        const totDev = merged.reduce((a, w) => a + devTot(w), 0);
        const onDev  = merged.reduce((a, w) => a + devOn(w), 0);
        const cam    = n(s.total_cameras) + dCam, camOn = n(s.online_cameras) + dCamOn;
        const summary = Object.assign({}, s, {
            total_regions: regions.length, total_warehouses: merged.length,
            total_devices: totDev, online_devices: onDev, offline_devices: totDev - onDev,
            uptime_pct: pctOf(onDev, totDev),
            total_cameras: cam, online_cameras: camOn, offline_cameras: cam - camOn,
            camera_coverage_pct: pctOf(camOn, cam),
            bts_clients: n(s.bts_clients) + dCli,
        });

        let offline = [];
        if (opts.alerts) {
            // Alerts from both NMSes; the same device reported by both is shown once (primary's).
            const sig = a => [a.warehouse_id, a.type || a.device_type, a.ip || a.device_ip || '',
                              a.ip || a.device_ip ? '' : String(a.device_name || a.name || '').trim().toLowerCase()].join('|');
            const seenA = new Set();
            offline = arr(pA).concat(arr(oA).filter(a => !dropOld.has(String(a.warehouse_id))))
                .filter(a => !isEpc(a.type || a.device_type))
                .filter(a => { const k = sig(a); if (seenA.has(k)) return false; seenA.add(k); return true; })
                .slice(0, opts.alertLimit || 100);
        }

        return { warehouses: merged, summary, regions, types, offline };
    }

    return { load, warehouses, isEpc, devTot, devOn, PRIMARY };
})();
</script>
