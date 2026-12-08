{{--
    Keeps every From/To date pair in a form consistent: To can't be before From and
    From can't be after To. The "no future dates" cap comes from the inputs' own max
    (set by App\Support\ReportDateRange) and is enforced again on the server.
--}}
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form').forEach(function (form) {
        var from = form.querySelector('input[type="date"][name="from_date"], input[type="date"][name="fromDate"]');
        var to   = form.querySelector('input[type="date"][name="to_date"], input[type="date"][name="toDate"]');
        if (!from || !to) return;

        var baseMin = from.min || to.min;
        var baseMax = to.max || from.max;

        function sync() {
            to.min   = from.value && (!baseMin || from.value > baseMin) ? from.value : (baseMin || '');
            from.max = to.value && (!baseMax || to.value < baseMax) ? to.value : (baseMax || '');
        }

        from.addEventListener('change', function () {
            if (from.value && to.value && to.value < from.value) to.value = from.value;
            sync();
        });
        to.addEventListener('change', function () {
            if (from.value && to.value && from.value > to.value) from.value = to.value;
            sync();
        });
        sync();
    });
});
</script>
