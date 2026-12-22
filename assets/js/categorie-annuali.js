/* global terzoContoCategorie */
(() => {
    const config = terzoContoCategorie;
    const requests = new Map();
    const pending = new WeakMap();

    function categories(year, type) {
        if (!/^[1-9][0-9]{3}$/.test(year) || !['entrata', 'uscita'].includes(type)) {
            return Promise.resolve([]);
        }
        const key = year + ':' + type;
        if (!requests.has(key)) {
            const query = new URLSearchParams({
                action: 'terzoconto_categorie_annuali',
                nonce: config.nonce,
                anno: year,
                tipo: type
            });
            requests.set(key, fetch(config.url + '?' + query, { credentials: 'same-origin' })
                .then((response) => response.json())
                .then((payload) => {
                    if (!payload.success) {
                        throw new Error(config.failed);
                    }
                    return payload.data;
                })
                .catch((error) => {
                    requests.delete(key);
                    throw error;
                }));
        }
        return requests.get(key);
    }

    function update(select, promise, showCode) {
        const selected = select.value;
        const marker = {};
        pending.set(select, marker);
        select.setAttribute('aria-busy', 'true');
        promise.then((rows) => {
            if (pending.get(select) !== marker) {
                return;
            }
            select.replaceChildren(new Option(config.placeholder, ''));
            rows.forEach((row) => {
                const label = showCode && row.codice ? row.codice + ' — ' + row.nome : row.nome;
                select.add(new Option(label, row.id, false, String(row.id) === selected));
            });
        }).catch(() => {
            if (pending.get(select) === marker) {
                select.replaceChildren(new Option(config.failed, ''));
            }
        }).finally(() => {
            if (pending.get(select) === marker) {
                select.removeAttribute('aria-busy');
            }
        });
    }

    function refreshBulk(form, select) {
        const selected = Array.from(form.querySelectorAll('input[name="movimento_ids[]"]:checked'));
        const options = Promise.all(selected.map((row) => categories(row.dataset.anno, row.dataset.tipo)))
            .then((sets) => {
                if (!sets.length) {
                    return [];
                }
                return sets.slice(1).reduce((common, current) => {
                    const ids = new Set(current.map((row) => row.id));
                    return common.filter((row) => ids.has(row.id));
                }, sets[0]);
            });
        update(select, options, false);
    }

    document.addEventListener('change', (event) => {
        const input = event.target;
        if (input.matches('input[type="date"], select[name="tipo"], select[name$="[tipo]"]')) {
            const scope = input.closest('tr') || input.form;
            const select = scope && scope.querySelector('[data-tc-category="riga"], [data-tc-category="movimento"]');
            if (select) {
                const date = scope.querySelector('input[type="date"]').value;
                const type = scope.querySelector('select[name="tipo"], select[name$="[tipo]"]').value;
                update(select, categories(date.slice(0, 4), type), true);
            }
        }
        if (input.type === 'checkbox' && input.form) {
            const select = input.form.querySelector('[data-tc-category="bulk"]');
            if (select) {
                // WordPress updates the row checkboxes when its header checkbox changes.
                window.setTimeout(() => refreshBulk(input.form, select), 0);
            }
        }
    });
})();
