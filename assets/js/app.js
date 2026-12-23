(function () {
    function fillIndex(html, index) {
        return html.split('__i__').join(index);
    }

    document.addEventListener('click', function (e) {
        var add = e.target.closest('[data-add-row]');
        if (add) {
            var cat = add.getAttribute('data-add-row');
            var tpl = document.getElementById('tpl-' + cat);
            var body = document.querySelector('[data-body="' + cat + '"]');
            if (!tpl || !body) return;
            var index = Date.now().toString(36) + Math.random().toString(16).slice(2, 8);
            body.insertAdjacentHTML('beforeend', fillIndex(tpl.innerHTML, index));
        }

        var remove = e.target.closest('[data-remove-row]');
        if (remove) {
            var row = remove.closest('tr');
            if (row) row.remove();
        }
    });

    document.querySelectorAll('[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                ev.preventDefault();
            }
        });
    });

    var typeSelect = document.querySelector('[data-place-type]');
    var placeSelect = document.querySelector('[data-place-list]');
    if (typeSelect && placeSelect) {
        var groups = {};
        try {
            groups = JSON.parse(placeSelect.getAttribute('data-places') || '{}');
        } catch (err) {
            groups = {};
        }
        var emptyLabel = placeSelect.getAttribute('data-empty') || '';

        function fillPlaces(type, selected) {
            var list = groups[type] || [];
            placeSelect.innerHTML = '';
            var first = document.createElement('option');
            first.value = '';
            first.textContent = emptyLabel;
            placeSelect.appendChild(first);
            list.forEach(function (item) {
                var opt = document.createElement('option');
                opt.value = String(item.id);
                opt.textContent = item.label;
                if (String(item.id) === String(selected)) {
                    opt.selected = true;
                }
                placeSelect.appendChild(opt);
            });
            placeSelect.disabled = list.length === 0;
        }

        fillPlaces(typeSelect.value, placeSelect.getAttribute('data-selected') || '');

        typeSelect.addEventListener('change', function () {
            fillPlaces(typeSelect.value, '');
            var add = document.querySelector('[data-add-place]');
            if (add) {
                var labels = {};
                try { labels = JSON.parse(add.getAttribute('data-add-labels') || '{}'); } catch (err) { labels = {}; }
                add.href = 'locations.php?type=' + encodeURIComponent(typeSelect.value) + '&action=new';
                if (labels[typeSelect.value]) add.textContent = labels[typeSelect.value];
            }
        });

        placeSelect.addEventListener('change', function () {
            if (!placeSelect.value) return;
            window.location = 'inventory.php?location_id=' + encodeURIComponent(placeSelect.value);
        });
    }
})();
