{{-- Shared behaviour for the create / edit user forms --}}
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form            = document.getElementById('userForm');
    var roleBoxes       = Array.prototype.slice.call(document.querySelectorAll('.role-checkbox'));
    var regionBox       = document.getElementById('region-container');
    var warehouseBox    = document.getElementById('warehouse-container');
    var noneBox         = document.getElementById('assign-none');
    var noneText        = document.getElementById('assign-none-text');
    var regionSelect    = document.getElementById('region_id');
    var regionLabel     = document.getElementById('region-label');
    var regionRequired  = document.getElementById('region-required');
    var regionHelp      = document.getElementById('region-help');
    var warehouseSelect = document.getElementById('warehouse_id');
    var warehouseSearch = document.getElementById('warehouse_search');
    var warehouseCount  = document.getElementById('warehouse-count');

    // role name -> 'warehouse' | 'region' | null (roles.scope)
    var roleScopes = @json(\Spatie\Permission\Models\Role::pluck('scope', 'name'));
    function scopeOf(name) { return roleScopes[name] || null; }
    function hasScope(roles, scope) { return roles.some(function (r) { return scopeOf(r) === scope; }); }

    function checkedRoles() {
        return roleBoxes.filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; });
    }

    /* ── Roles: Region Officer and Warehouse Officer can't be combined ── */
    roleBoxes.forEach(function (cb) {
        cb.addEventListener('change', function () {
            // A warehouse-level and a region-level role can't be combined.
            var mine = scopeOf(cb.value);
            if (cb.checked && mine) {
                roleBoxes.forEach(function (o) {
                    var s = scopeOf(o.value);
                    if (o !== cb && s && s !== mine) o.checked = false;
                });
            }
            updateScope();
        });
    });

    /* ── Show the right region / warehouse fields for the chosen role ── */
    function updateScope() {
        var roles = checkedRoles();
        var isRO  = hasScope(roles, 'region');
        var isWO  = hasScope(roles, 'warehouse');

        regionBox.style.display    = (isRO || isWO) ? '' : 'none';
        warehouseBox.style.display = isWO ? '' : 'none';
        noneBox.style.display      = (isRO || isWO) ? 'none' : '';
        noneText.textContent       = roles.length
            ? 'This role has access to all regions and warehouses. Nothing to assign.'
            : 'Select a role first.';

        if (isRO) {
            regionLabel.textContent      = 'Region';
            regionRequired.style.display = '';
            regionHelp.textContent       = 'The officer will only see warehouses in this region.';
        } else if (isWO) {
            regionLabel.textContent      = 'Filter by region';
            regionRequired.style.display = 'none';
            regionHelp.textContent       = '';
        }
        filterWarehouses();
    }

    /* ── Warehouse list: filter by region + search text ── */
    function filterWarehouses() {
        var region  = regionSelect.value;
        var text    = (warehouseSearch.value || '').trim().toLowerCase();
        var visible = 0;
        Array.prototype.forEach.call(warehouseSelect.options, function (opt) {
            var show = (!region || opt.dataset.region === region) &&
                       (!text || (opt.dataset.label || '').indexOf(text) !== -1);
            opt.hidden = !show;
            if (!show && opt.selected) opt.selected = false;
            if (show) visible++;
        });
        warehouseCount.textContent = visible + ' of ' + warehouseSelect.options.length + ' shown.';
        updateUnlinked();
    }

    regionSelect.addEventListener('change', filterWarehouses);
    warehouseSearch.addEventListener('input', filterWarehouses);

    // Picking a warehouse fills in its region and warns if it isn't linked to NMS
    var unlinkedNote = document.getElementById('warehouse-unlinked');
    function updateUnlinked() {
        var opt = warehouseSelect.options[warehouseSelect.selectedIndex];
        if (unlinkedNote) unlinkedNote.style.display = (opt && opt.dataset.linked === '0') ? '' : 'none';
    }
    warehouseSelect.addEventListener('change', function () {
        var opt = warehouseSelect.options[warehouseSelect.selectedIndex];
        if (opt && opt.dataset.region && !regionSelect.value) {
            regionSelect.value = opt.dataset.region;
            filterWarehouses();
        }
        updateUnlinked();
    });
    updateUnlinked();

    /* ── Password helpers ── */
    var pw      = document.getElementById('password');
    var pw2     = document.getElementById('password_confirmation');
    var bar     = document.getElementById('pwStrength');
    var hint    = document.getElementById('pwHint');
    var pwBase  = hint ? hint.textContent : '';

    function strength(v) {
        var s = 0;
        if (v.length >= 6)  s++;
        if (v.length >= 10) s++;
        if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++;
        if (/\d/.test(v)) s++;
        if (/[^A-Za-z0-9]/.test(v)) s++;
        return s;
    }
    function updateStrength() {
        if (!bar) return;
        var v = pw.value, s = strength(v);
        var colors = ['#dc3545', '#dc3545', '#fd7e14', '#ffc107', '#20c997', '#198754'];
        var words  = ['Too short', 'Weak', 'Fair', 'Good', 'Strong', 'Very strong'];
        bar.style.width      = v ? (s * 20 || 8) + '%' : '0';
        bar.style.background = colors[s];
        hint.textContent     = v ? words[s] + (v.length < 6 ? ' (minimum 6 characters)' : '') : pwBase;
    }
    pw.addEventListener('input', updateStrength);

    document.querySelectorAll('.js-toggle-pw').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var show = pw.type === 'password';
            pw.type = pw2.type = show ? 'text' : 'password';
            btn.querySelector('i').className = show ? 'ri-eye-line' : 'ri-eye-off-line';
        });
    });

    document.querySelectorAll('.js-generate').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789@#$%';
            var arr = new Uint32Array(12), out = '';
            window.crypto.getRandomValues(arr);
            for (var i = 0; i < arr.length; i++) out += chars[arr[i] % chars.length];
            pw.value = pw2.value = out;
            pw.type = pw2.type = 'text';
            document.querySelectorAll('.js-toggle-pw i').forEach(function (i) { i.className = 'ri-eye-line'; });
            pw.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    document.querySelectorAll('.js-copy-pw').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!pw.value) return;
            navigator.clipboard.writeText(pw.value).then(function () {
                var i = btn.querySelector('i');
                i.className = 'ri-check-line';
                setTimeout(function () { i.className = 'ri-file-copy-line'; }, 1500);
            });
        });
    });

    /* ── Permissions: search, select all / clear, counter ── */
    var permBoxes = Array.prototype.slice.call(document.querySelectorAll('.perm-checkbox'));
    var permCount = document.getElementById('permCount');
    function updatePermCount() {
        permCount.textContent = permBoxes.filter(function (c) { return c.checked; }).length + ' selected';
    }
    permBoxes.forEach(function (c) { c.addEventListener('change', updatePermCount); });

    var permSearch = document.getElementById('permSearch');
    if (permSearch) {
        permSearch.addEventListener('input', function () {
            var t = permSearch.value.trim().toLowerCase();
            document.querySelectorAll('.perm-item').forEach(function (el) {
                el.style.display = !t || el.dataset.name.indexOf(t) !== -1 ? '' : 'none';
            });
        });
        function setVisible(state) {
            document.querySelectorAll('.perm-item').forEach(function (el) {
                if (el.style.display !== 'none') el.querySelector('input').checked = state;
            });
            updatePermCount();
        }
        document.getElementById('permAll').addEventListener('click', function () { setVisible(true); });
        document.getElementById('permNone').addEventListener('click', function () { setVisible(false); });
    }

    /* ── Check before submitting ── */
    form.addEventListener('submit', function (e) {
        var problems = [];
        var roles = checkedRoles();

        if (!roles.length) problems.push('Select a role.');
        if (hasScope(roles, 'region') && !regionSelect.value) {
            regionSelect.classList.add('is-invalid'); problems.push('Select a region.');
        }
        if (hasScope(roles, 'warehouse') && !warehouseSelect.value) {
            warehouseSelect.classList.add('is-invalid'); problems.push('Select a warehouse.');
        }
        if ((pw.required || pw.value) && pw.value !== pw2.value) {
            pw2.classList.add('is-invalid'); problems.push('Passwords do not match.');
        } else {
            pw2.classList.remove('is-invalid');
        }

        if (problems.length) {
            e.preventDefault();
            alert(problems.join('\n'));
            return;
        }
        form.querySelector('button:not([type=button])').disabled = true;
    });

    updateScope();
    updatePermCount();
});
</script>
