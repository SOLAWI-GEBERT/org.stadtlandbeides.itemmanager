/** "Future Item Scan" of a contact; the common part is js/itemScan.js */
CRM.$(function($) {
    var ts = CRM.ts('org.stadtlandbeides.itemmanager');

    function countOf(property) {
        return function(items) {
            return items.filter(function(item) { return item[property]; }).length;
        };
    }

    // Findings of "Check composition": item missing in an instalment, additional item, other quantity
    function getCompositionRow(item, h) {
        var row = {
            date: h.escHtml(item.contrib_date),
            label: h.escHtml(item.item_label),
            qty: h.escHtml(item.item_quantity),
            price: h.formatMoney4(item.item_price)
        };
        if (item.missing_item) {
            return $.extend(row, {
                rowClass: 'missing-row',
                errorClass: 'missing-label',
                checkbox: h.checkbox('addlist', item.missing_item),
                label: '<span class="missing-label">' + h.escHtml(item.missing_item.label) + '</span>',
                qty: h.escHtml(item.missing_item.qty),
                price: h.formatMoney4(item.change_price),
                total: h.formatMoney4(item.change_total),
                tax: h.formatMoney4(item.change_tax)
            });
        }
        if (item.extra_item) {
            return $.extend(row, {
                rowClass: 'extra-row',
                errorClass: 'extra-label',
                checkbox: h.checkbox('cancellist', item.extra_item),
                label: '<span class="extra-label">' + row.label + '</span>',
                total: h.formatMoney4(item.item_total),
                tax: h.formatMoney4(item.item_tax)
            });
        }
        if (item.qty_sync) {
            return $.extend(row, {
                rowClass: 'missing-row',
                errorClass: 'missing-label',
                checkbox: h.checkbox('syncqtylist', item.qty_sync),
                qty: h.change(row.qty, h.escHtml(item.qty_sync.target_qty)),
                total: h.formatMoney4(item.change_total),
                tax: h.formatMoney4(item.change_tax)
            });
        }
        return null;
    }

    CRM.itemmanagerScan({
        prefix: 'futurescan',
        texts: {
            starting: ts('Starting scan...'),
            scanned: function(response) {
                return ts('Scanned %1 of %2 contributions...', {1: response.processed, 2: response.total});
            },
            complete: ts('Scan complete.'),
            nothingFound: ts('No inconsistencies found in future contributions.')
        },
        getFilters: function() {
            return {
                basis: $('#scan_basis').val(),
                filter_sync: $('#filter_sync').is(':checked') ? 1 : 0,
                filter_harmonize: $('#filter_harmonize').is(':checked') ? 1 : 0,
                filter_orphan: $('#filter_orphan').is(':checked') ? 1 : 0,
                filter_composition: $('#filter_composition').is(':checked') ? 1 : 0,
                date_from: $('#date_from').val()
            };
        },
        // One request for everything: the server reads the values of the template instalment only once,
        // before the first change
        lists: [
            {name: 'createlist', json: true},
            {name: 'deletelist'},
            {name: 'viewlist'},
            {name: 'addlist', json: true},
            {name: 'syncqtylist', json: true},
            {name: 'cancellist'}
        ],
        stats: [
            {label: ts('Missing items'), count: countOf('missing_item')},
            {label: ts('Extra items'), count: countOf('extra_item')},
            {label: ts('Qty mismatches'), count: countOf('qty_sync')}
        ],
        getRow: getCompositionRow,
        counters: {
            added: ts('%1 item(s) added.'),
            cancelled: ts('%1 item(s) cancelled.'),
            synced: ts('%1 qty synced.')
        },
        // Refresh the parent page (contribution list) when changes were made
        onFinished: function(sum) {
            if (sum.updated + sum.deleted + sum.created + sum.added + sum.cancelled + sum.synced > 0) {
                CRM.refreshParent('#futurescan-update-btn');
            }
        }
    });
});
