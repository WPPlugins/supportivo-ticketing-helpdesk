jQuery(function ($) {

    const $jsonInput = $('#_supportivo_packages');
    const $ui = $('#supportivo-packages-ui');

    if (!$jsonInput.length || !$ui.length) return;

    let packages = [];
    try {
        packages = JSON.parse($jsonInput.val() || '[]');
        if (!Array.isArray(packages)) packages = [];
    } catch (e) { packages = []; }

    $('<style>').text(`
        .spv-wrap { font-family: -apple-system, sans-serif; }

        .spv-table-wrap {
            border: 1px solid #ddd;
            border-radius: 6px;
            overflow: hidden;
            margin: 12px 0;
        }

        .spv-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .spv-table thead th {
            background: #f6f7f7;
            padding: 8px 10px;
            text-align: left;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .6px;
            color: #50575e;
            border-bottom: 1px solid #ddd;
            white-space: nowrap;
        }

        .spv-table tbody tr {
            border-bottom: 1px solid #f0f0f0;
        }

        .spv-table tbody tr:last-child {
            border-bottom: none;
        }

        .spv-table tbody tr:hover {
            background: #fafafa;
        }

        .spv-table td {
            padding: 8px 10px;
            vertical-align: middle;
        }

        .spv-table input[type="text"],
        .spv-table input[type="number"] {
            width: 100%;
            padding: 5px 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
            box-sizing: border-box;
        }

        .spv-table input:focus {
            border-color: #2271b1;
            outline: none;
            box-shadow: 0 0 0 1px #2271b1;
        }

        .spv-table select {
            width: 100%;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
        }

        .spv-price-wrap {
            display: flex;
            align-items: center;
        }

        .spv-price-wrap input {
            border-radius: 4px !important;
            width: 80px !important;
        }

        .spv-remove-btn {
            background: none;
            border: none;
            cursor: pointer;
            color: #b32d2e;
            font-size: 18px;
            line-height: 1;
            padding: 4px 8px;
            border-radius: 3px;
            display: block;
            margin: 0 auto;
        }

        .spv-remove-btn:hover {
            background: #fce8e8;
        }

        .spv-add-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #2271b1;
            color: #fff;
            border: none;
            padding: 7px 14px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 500;
            margin-top: 4px;
        }

        .spv-add-btn:hover { background: #135e96; }

        .spv-empty {
            color: #888;
            font-size: 13px;
            font-style: italic;
            padding: 12px 0;
        }

        .spv-col-id     { width: 110px; }
        .spv-col-label  { min-width: 160px; }
        .spv-col-min    { width: 90px; }
        .spv-col-expiry { width: 140px; }
        .spv-col-days   { width: 70px; }
        .spv-col-del    { width: 36px; }
    `).appendTo('head');

    const $wrap = $('<div class="spv-wrap"></div>');
    const $tWrap = $('<div class="spv-table-wrap"></div>');
    const $table = $(`
        <table class="spv-table">
            <thead>
                <tr>
                    <th class="spv-col-id">ID / Slug</th>
                    <th class="spv-col-label">Label (customer sees)</th>
                    <th class="spv-col-min">Minutes</th>
                    <th class="spv-col-price">Price</th>
                    <th class="spv-col-expiry">Expiry</th>
                    <th class="spv-col-days">Days</th>
                    <th class="spv-col-del"></th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    `);
    const $addBtn = $('<button type="button" class="spv-add-btn">＋ Add Package</button>');

    $tWrap.append($table);
    $wrap.append($tWrap).append($addBtn);
    $ui.append($wrap);

    function sanitizeKey(v) {
        return (v || '').toLowerCase().replace(/[^a-z0-9_]/g, '').substr(0, 32);
    }

    function syncJSON() {
        $jsonInput.val(JSON.stringify(packages));
    }

    function render() {
        const $tbody = $table.find('tbody').empty();

        if (!packages.length) {
            $tbody.append('<tr><td colspan="7" class="spv-empty">No packages yet. Click "Add Package" to create one.</td></tr>');
            syncJSON();
            return;
        }

        packages.forEach(function (pkg, index) {
            const $tr = $(`
                <tr>
                    <td class="spv-col-id">
                        <input type="text" class="pkg-id" value="${pkg.id || ''}" placeholder="starter">
                    </td>
                    <td class="spv-col-label">
                        <input type="text" class="pkg-label" value="${pkg.label || ''}" placeholder="Starter – 5 hours">
                    </td>
                    <td class="spv-col-min">
                        <input type="number" class="pkg-minutes" min="1" value="${pkg.minutes || ''}" placeholder="300">
                    </td>
                    <td class="spv-col-price">
                        <div class="spv-price-wrap">
                            <input type="number" class="pkg-price" min="0" step="0.01" value="${pkg.price != null ? pkg.price : ''}" placeholder="49.00">
                        </div>
                    </td>
                    <td class="spv-col-expiry">
                        <select class="pkg-expiry">
                            <option value="year">After 1 year</option>
                            <option value="days">After X days</option>
                            <option value="never">Never expires</option>
                        </select>
                    </td>
                    <td class="spv-col-days">
                        <input type="number" class="pkg-days" min="1" value="${pkg.expiry_days || ''}" placeholder="90">
                    </td>
                    <td class="spv-col-del">
                        <button type="button" class="spv-remove-btn" title="Remove">✕</button>
                    </td>
                </tr>
            `);

            $tr.find('.pkg-expiry').val(pkg.expiry_mode || 'year');
            $tr.find('.pkg-days').prop('disabled', (pkg.expiry_mode || 'year') !== 'days');

            let idManual = !!pkg.id;

            $tr.on('input change', '.pkg-label', function () {
                if (!idManual) {
                    $tr.find('.pkg-id').val(sanitizeKey($(this).val()));
                }
                save();
            });

            $tr.on('input', '.pkg-id', function () {
                idManual = true;
                save();
            });

            $tr.on('change', '.pkg-expiry', function () {
                $tr.find('.pkg-days').prop('disabled', $(this).val() !== 'days');
                save();
            });

            $tr.on('input change', '.pkg-minutes, .pkg-price, .pkg-days', save);

            function save() {
                const expiryMode = $tr.find('.pkg-expiry').val();
                packages[index] = {
                    id: sanitizeKey($tr.find('.pkg-id').val()),
                    label: $tr.find('.pkg-label').val().trim(),
                    minutes: parseInt($tr.find('.pkg-minutes').val(), 10) || 0,
                    price: parseFloat($tr.find('.pkg-price').val()) || 0,
                    expiry_mode: expiryMode,
                    expiry_days: expiryMode === 'days' ? parseInt($tr.find('.pkg-days').val(), 10) || 0 : 0,
                };
                syncJSON();
            }

            $tr.find('.spv-remove-btn').on('click', function () {
                packages.splice(index, 1);
                render();
            });

            $tbody.append($tr);
        });

        syncJSON();
    }

    $addBtn.on('click', function () {
        packages.push({ id: '', label: '', minutes: 0, price: 0, expiry_mode: 'year', expiry_days: 0 });
        render();
    });

    render();
});