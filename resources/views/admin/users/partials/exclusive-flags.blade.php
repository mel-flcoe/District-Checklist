<script>
    (function () {
        const admin = document.getElementById('is_district_admin');
        const view = document.getElementById('is_district_view');
        if (!admin || !view) {
            return;
        }

        const sync = function (changed, other) {
            if (changed.checked) {
                other.checked = false;
            }
        };

        admin.addEventListener('change', function () { sync(admin, view); });
        view.addEventListener('change', function () { sync(view, admin); });
    })();
</script>
