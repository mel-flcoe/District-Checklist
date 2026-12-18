<script>
    (function () {
        const manager = document.getElementById('is_district_manager');
        const admin = document.getElementById('is_district_admin');
        const view = document.getElementById('is_district_view');
        if (!view) {
            return;
        }

        const clearView = function () {
            view.checked = false;
        };

        const clearWriteFlags = function () {
            if (manager) {
                manager.checked = false;
            }
            if (admin) {
                admin.checked = false;
            }
        };

        if (manager) {
            manager.addEventListener('change', function () {
                if (manager.checked) {
                    clearView();
                }
            });
        }

        if (admin) {
            admin.addEventListener('change', function () {
                if (admin.checked) {
                    clearView();
                }
            });
        }

        view.addEventListener('change', function () {
            if (view.checked) {
                clearWriteFlags();
            }
        });
    })();
</script>
