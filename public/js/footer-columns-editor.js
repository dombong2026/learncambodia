(() => {
    'use strict';
    document.querySelectorAll('[data-footer-column]').forEach(column => {
        const rows = Array.from(column.querySelectorAll('[data-footer-row]'));
        const add = column.querySelector('[data-footer-add]');
        const fields = row => Array.from(row.querySelectorAll('[data-footer-field]'));
        const values = row => fields(row).map(input => input.value);
        const set = (row, data) => {
            fields(row).forEach((input, i) => { input.value = data[i] || ''; });
            row.querySelector('details').open = Boolean(data[2] || data[3]);
        };
        const initial = rows.map(values).filter(data => data.some(v => v.trim()));
        let count = initial.length;
        rows.forEach((row, i) => set(row, initial[i] || []));
        const refresh = () => {
            rows.forEach((row, i) => {
                row.hidden = i >= count;
                fields(row).forEach(input => { input.disabled = row.hidden; });
                row.querySelectorAll('[data-footer-action]').forEach(button => {
                    button.hidden = false;
                    button.disabled = (button.dataset.footerAction === 'up' && i === 0) ||
                        (button.dataset.footerAction === 'down' && i === count - 1);
                });
            });
            add.hidden = false;
            add.disabled = count >= rows.length;
        };
        add.addEventListener('click', () => {
            if (count >= rows.length) return;
            set(rows[count], []);
            count += 1;
            refresh();
            fields(rows[count - 1])[0].focus();
        });
        rows.forEach((row, i) => row.querySelectorAll('[data-footer-action]').forEach(button => {
            button.addEventListener('click', () => {
                if (i >= count) return;
                const action = button.dataset.footerAction;
                if (action === 'remove') {
                    for (let j = i; j < count - 1; j++) set(rows[j], values(rows[j + 1]));
                    set(rows[count - 1], []);
                    count -= 1;
                    refresh();
                    (count ? fields(rows[Math.min(i, count - 1)])[0] : add).focus();
                    return;
                }
                const next = action === 'up' ? i - 1 : i + 1;
                if (next < 0 || next >= count) return;
                const previous = values(row);
                set(row, values(rows[next]));
                set(rows[next], previous);
                refresh();
                rows[next].querySelector('[data-footer-action="'+action+'"]').focus();
            });
        }));
        refresh();
    });
})();
