{{-- Sync recurrence end visibility and Monthly horizon nudge (do not overwrite horizon > 3). --}}
<script>
    (function () {
        const recurrence = document.getElementById('recurrence');
        const endLabel = document.querySelector('label[for="recurrence_end_date"]');
        const endInput = document.getElementById('recurrence_end_date');
        const horizon = document.getElementById('horizon_months');
        if (!recurrence || !endInput || !horizon) {
            return;
        }

        const syncRecurrenceEnd = function () {
            const show = recurrence.value !== 'none';
            if (endLabel) {
                endLabel.hidden = !show;
                endLabel.style.display = show ? '' : 'none';
            }
            endInput.hidden = !show;
            endInput.style.display = show ? '' : 'none';
            if (!show) {
                endInput.value = '';
            }
        };

        const nudgeMonthlyHorizon = function () {
            if (recurrence.value !== 'monthly') {
                return;
            }
            const raw = String(horizon.value || '').trim();
            if (raw === '') {
                horizon.value = '3';
                return;
            }
            const value = Number.parseInt(raw, 10);
            if (!Number.isFinite(value) || value <= 3) {
                horizon.value = '3';
            }
        };

        recurrence.addEventListener('change', function () {
            syncRecurrenceEnd();
            nudgeMonthlyHorizon();
        });

        syncRecurrenceEnd();
    })();
</script>
