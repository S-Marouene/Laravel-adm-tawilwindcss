@if ($waitlist->isNotEmpty())
<script>
(function () {
    var form        = document.getElementById(@json($formId ?? 'planned-create-form'));
    var box         = document.getElementById(@json($boxId ?? 'create-waitlist-box'));
    var territorial = @json($filterByTerritory ?? false);
    if (!form || !box) return;

    var requireTerritory = box.getAttribute('data-require-territory') === '1';
    var count   = document.getElementById(box.id + '-count');
    var empty   = document.getElementById(box.id + '-empty');
    var awaitEl = document.getElementById(box.id + '-await-ciblage');
    var select  = form.querySelector('select[name="training_type"]');
    var groups  = Array.prototype.slice.call(box.querySelectorAll('[data-create-waitlist-type]'));
    var targetWrap = document.getElementById('planned-targets');

    function territoryTargets() {
        if (!territorial || !targetWrap) return [];

        return Array.prototype.slice.call(targetWrap.querySelectorAll('.planned-target-row'))
            .map(function (row) {
                var gov = row.querySelector('.target-gov-select');
                var del = row.querySelector('.target-del-select');
                if (!gov || !gov.value) return null;

                return {
                    gov: String(gov.value),
                    del: del && del.value ? String(del.value) : ''
                };
            })
            .filter(Boolean);
    }

    // Targeted sessions must wait for a ciblage: until the manager picks at
    // least one target, no waiting person is proposed (and none can be sent).
    function hasCiblage(targets) {
        return !requireTerritory || targets.length > 0;
    }

    function matchesTerritory(row, targets) {
        if (!territorial) return true;
        if (!hasCiblage(targets)) return false;

        var rowGov = row.getAttribute('data-waitlist-gov') || '';
        var rowDel = row.getAttribute('data-waitlist-del') || '';

        function matches(gov, del) {
            if (!gov || String(rowGov) !== String(gov)) return false;
            return !del || String(rowDel) === String(del);
        }

        return targets.some(function (target) {
            return matches(target.gov, target.del);
        });
    }

    function sync() {
        var type   = select ? select.value : '';
        var targets = territoryTargets();
        var ready  = hasCiblage(targets);
        var people = 0;

        groups.forEach(function (group) {
            var active = group.getAttribute('data-create-waitlist-type') === type;
            group.classList.toggle('hidden', !active);

            Array.prototype.slice.call(group.querySelectorAll('[data-waitlist-row]')).forEach(function (row) {
                var match = active && ready && matchesTerritory(row, targets);
                row.classList.toggle('hidden', !match);
                row.querySelectorAll('input[type="checkbox"]').forEach(function (checkbox) {
                    checkbox.disabled = !match;
                });

                if (match) {
                    people += parseInt(row.getAttribute('data-people-count') || '0', 10);
                }
            });
        });

        // Keep the panel visible: until a ciblage is chosen no person matches,
        // so it simply shows 0 and its empty message.
        box.classList.remove('hidden');
        if (awaitEl) awaitEl.classList.toggle('hidden', ready);

        if (count) count.textContent = people;
        if (empty) empty.classList.toggle('hidden', people > 0);
    }

    if (select) select.addEventListener('change', sync);

    if (territorial) {
        // Targets and their delegation selects are added/removed dynamically;
        // event delegation on the form catches every change and add/remove click.
        form.addEventListener('change', sync);
        form.addEventListener('click', sync);
    }

    sync();
}());
</script>
@endif
