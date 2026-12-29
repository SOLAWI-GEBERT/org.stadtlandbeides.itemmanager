/**
 * Scan pages for line items ("Item Maintenance", "Update Items" and "Future Item Scan"): run the analysis in
 * batches, list the findings and apply the selected ones. What differs between the pages comes in as options:
 *
 * - prefix: prefix of the element ids of the page
 * - texts: starting, scanned (function(response)), complete, nothingFound
 * - getFilters: function() with the filters; applying uses those of the analysis, so that exactly the shown
 *   changes are made, even if the form was changed in the meantime
 * - lists: lists of a request in the order they are applied: {name, json: value is an object, weight}
 * - blockSize: weight applied per request; without it everything goes into one request
 * - extraColumns: number of columns after the date; getExtraCells: function(item, isLineItem) returns their cells
 * - stats: further statistics {label, count: function(items)}; statsFirst: those above the common ones
 * - getRow: function(item, helpers) returns the row of a finding only this page knows, else null
 * - counters: messages for further counters of the response ("%1" is the number)
 * - onFinished: function(sum, helpers) after everything is applied
 */
CRM.itemmanagerScan = function(options) {
    var $ = CRM.$;
    var ts = CRM.ts('org.stadtlandbeides.itemmanager');
    var batchSize = 10;
    var analyzeUrl = $('#' + options.prefix + '-analyze-url').val();
    var blockSize = options.blockSize || Infinity;
    var allItems = [];
    var filters = {};
    var updating = false;
    var counters = $.extend({
        updated: ts('%1 item(s) updated.'),
        deleted: ts('%1 orphan(s) deleted.'),
        created: ts('%1 instalment(s) created.')
    }, options.counters);

    // Elements of this page: in a popup the script is loaded again each time, and a run that is still
    // active after closing the popup must not touch the new one
    var $startBtn = el('start-analysis');
    var $updateBtn = el('update-btn');
    var $resultsArea = el('results-area');
    var $resultsBody = el('results-body');
    var $selectAll = $resultsArea.find('#select_all');
    var $statsArea = el('stats-area');
    var $progressBar = el('progress-bar');
    var $progressLabel = el('progress-label');
    var $updateArea = el('update-progress-area');
    var $updateBar = el('update-progress-bar');
    var $updateLabel = el('update-progress-label');

    var helpers = {
        escHtml: escHtml,
        escAttr: escAttr,
        formatMoney4: formatMoney4,
        change: change,
        checkbox: checkbox,
        isOpen: isOpen,
        restart: function() { $startBtn.trigger('click'); }
    };

    function el(name) {
        return $('#' + options.prefix + '-' + name);
    }

    function isOpen() {
        return document.contains($startBtn[0]);
    }

    // the reason given by the server (e.g. missing permission), else the general message
    function failMessage(xhr) {
        return (xhr.responseJSON && xhr.responseJSON.error_message) || ts('Connection error. Please try again.');
    }

    //region Analysis
    $startBtn.on('click', function(e) {
        e.preventDefault();
        allItems = [];
        filters = options.getFilters();
        $resultsArea.hide();
        $statsArea.hide();
        $updateArea.hide();
        el('progress-area').show();
        $progressBar.css({'width': '0%', 'background': ''});
        $progressLabel.text(options.texts.starting);
        $startBtn.prop('disabled', true);

        runBatch(0);
    });

    function runBatch(offset) {
        $.ajax({
            url: analyzeUrl,
            type: 'GET',
            dataType: 'json',
            data: $.extend({mode: 'analyze', offset: offset, limit: batchSize}, filters)
        })
        .done(function(response) {
            allItems = allItems.concat(response.items || []);

            var pct = response.total > 0 ? Math.round((response.processed / response.total) * 100) : 100;
            $progressBar.css('width', pct + '%');
            $progressLabel.text(options.texts.scanned(response));

            if (response.done) {
                analysisComplete();
            } else {
                runBatch(response.processed);
            }
        })
        .fail(function(xhr) {
            $progressBar.css({'width': '100%', 'background': '#f44336'});
            $progressLabel.text(failMessage(xhr));
            $startBtn.prop('disabled', false);
        });
    }

    function analysisComplete() {
        $progressBar.css('width', '100%');
        $progressLabel.text(options.texts.complete);
        $startBtn.prop('disabled', false);

        showStatistics();
        renderResults();
    }

    function countOf(property) {
        return function(items) {
            return items.filter(function(item) { return item[property]; }).length;
        };
    }

    function showStatistics() {
        var stats = (options.statsFirst || []).concat([
            {label: ts('Total affected items'), count: function(items) { return items.length; }},
            {label: ts('Label changes'), count: countOf('update_label')},
            {label: ts('Price changes'), count: countOf('update_price')},
            {label: ts('Date changes'), count: countOf('update_date')},
            {label: ts('Orphaned relations'), count: countOf('empty_relation_id')},
            {label: ts('Missing instalments'), count: countOf('missing_contribution')}
        ], options.stats || []);

        el('stats-content').html('<table class="report-layout">' + stats.map(function(stat) {
            return '<tr><td><strong>' + stat.label + '</strong></td><td>' + stat.count(allItems) + '</td></tr>';
        }).join('') + '</table>');
        $statsArea.show();
    }
    //endregion

    //region List of findings
    function renderResults() {
        $selectAll.prop('checked', false);
        if (allItems.length === 0) {
            $resultsBody.html('<tr><td colspan="' + (9 + (options.extraColumns || 0)) + '" class="help">' +
                options.texts.nothingFound + '</td></tr>');
        } else {
            $resultsBody.html(allItems.map(renderRow).join(''));
        }
        $resultsArea.show();
        $updateBtn.toggle(allItems.length > 0);
    }

    function renderRow(item, index) {
        var row = gapRow(item) || orphanRow(item) || (options.getRow && options.getRow(item, helpers)) || lineItemRow(item);
        return '<tr class="' + (index % 2 === 0 ? 'odd-row' : 'even-row') + (row.rowClass ? ' ' + row.rowClass : '') + '">' +
            '<td>' + row.checkbox + '</td>' +
            '<td>' + row.date + '</td>' +
            (options.getExtraCells ? options.getExtraCells(item, !row.rowClass) : '') +
            '<td>' + escHtml(item.member_name) + '</td>' +
            '<td>' + row.label + '</td>' +
            '<td>' + row.qty + '</td>' +
            '<td>' + row.price + '</td>' +
            '<td>' + row.total + '</td>' +
            '<td>' + row.tax + '</td>' +
            '<td><span class="' + row.errorClass + '">' + escHtml(item.change_error) + '</span></td>' +
            '</tr>';
    }

    // Missing instalment: values of the line items it would get, one per line
    function gapRow(item) {
        var gap = item.missing_contribution;
        if (!gap) return null;
        var lines = gap.lines || [];
        function perLine(format) {
            return lines.map(format).join('<br/>') || '&mdash;';
        }
        return {
            rowClass: 'orphan-row',
            errorClass: 'orphan-error',
            // none if the plan has no instalment to copy
            checkbox: lines.length === 0 ? '&mdash;' : checkbox('createlist',
                {contact_id: gap.contact_id, recur_id: gap.recur_id, expected_date: gap.expected_date}, ts('Create')),
            date: escHtml(item.change_date),
            label: perLine(function(l) { return escHtml(l.label); }),
            qty: perLine(function(l) { return escHtml(l.qty); }),
            price: perLine(function(l) { return formatMoney4(l.unit_price); }),
            total: perLine(function(l) { return formatMoney4(l.line_total); }),
            tax: perLine(function(l) { return formatMoney4(l.tax_amount); })
        };
    }

    function orphanRow(item) {
        if (!item.empty_relation_id) return null;
        return {
            rowClass: 'orphan-row',
            errorClass: 'orphan-error',
            checkbox: checkbox('deletelist', item.empty_relation_id, ts('Delete')),
            date: '&mdash;', label: '&mdash;', qty: '&mdash;', price: '&mdash;', total: '&mdash;', tax: '&mdash;'
        };
    }

    function lineItemRow(item) {
        function money(changed, from, to) {
            return changed ? change(formatMoney4(from), formatMoney4(to)) : formatMoney4(from);
        }
        return {
            errorClass: 'changed_data',
            checkbox: checkbox('viewlist', item.line_id),
            date: item.update_date ? change(escHtml(item.contrib_date), escHtml(item.change_date)) : escHtml(item.contrib_date),
            label: item.update_label ? change(escHtml(item.item_label), escHtml(item.change_label)) : escHtml(item.item_label),
            qty: escHtml(item.item_quantity),
            price: money(item.update_price, item.item_price, item.change_price),
            total: money(item.update_price, item.item_total, item.change_total),
            tax: money(item.update_price, item.item_tax, item.change_tax)
        };
    }

    function change(from, to) {
        return '<span class="changed_data">' + from + '<br/>' + ts('change to') + '<br/>' + to + '</span>';
    }

    // Checkbox of a finding; an object is sent as JSON
    function checkbox(list, value, label) {
        var input = '<input type="checkbox" name="' + list + '[]" value="' +
            escAttr(typeof value === 'object' ? JSON.stringify(value) : value) + '"/>';
        return label ? '<label class="orphan-delete-label">' + input + ' ' + label + '</label>' : input;
    }

    function formatMoney4(val) {
        var n = parseFloat(val);
        return isNaN(n) ? '0.0000' : n.toFixed(4);
    }

    function escHtml(str) {
        if (!str && str !== 0) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function escAttr(str) {
        return escHtml(str).replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    //endregion

    //region Apply
    $selectAll.on('change', function() {
        $resultsBody.find('input[type=checkbox]').not(':disabled').prop('checked', $(this).is(':checked'));
    });

    $updateBtn.on('click', function(e) {
        e.preventDefault();

        var $selected = $resultsBody.find('input[type=checkbox]:checked').not(':disabled');
        if ($selected.length === 0) {
            CRM.alert(ts('No items selected.'), ts('Info'), 'info');
            return;
        }

        setUpdating(true);
        applyBlocks(buildBlocks($selected), $selected.length);
    });

    // Leaving the page would stop after the current block
    $(window).on('beforeunload', function(e) {
        if (updating) {
            e.preventDefault();
            return '';
        }
    });

    function setUpdating(active) {
        updating = active;
        $updateBtn.add($startBtn).add($selectAll).prop('disabled', active);
        $resultsBody.find('tr:not(.done-row) input').prop('disabled', active);
    }

    // Split the selection into requests, in the order of the lists
    function buildBlocks($selected) {
        var blocks = [];
        var weight = 0;
        options.lists.forEach(function(list) {
            $selected.filter('[name="' + list.name + '[]"]').each(function() {
                var itemWeight = list.weight || 1;
                if (blocks.length === 0 || weight + itemWeight > blockSize) {
                    var data = {};
                    options.lists.forEach(function(l) { data[l.name] = []; });
                    blocks.push({data: data, inputs: []});
                    weight = 0;
                }
                var block = blocks[blocks.length - 1];
                block.data[list.name].push(list.json ? JSON.parse($(this).val()) : $(this).val());
                block.inputs.push(this);
                weight += itemWeight;
            });
        });
        return blocks;
    }

    // Apply the blocks one after the other; stops at the first request that fails
    function applyBlocks(blocks, total) {
        var sum = {errors: []};
        var processed = 0;
        var done = 0; // without the rows that had an error

        function showProgress() {
            $updateBar.css({'width': Math.round(processed / total * 100) + '%', 'background': ''});
            $updateLabel.text(ts('Applied %1 of %2 selected items...', {1: processed, 2: total}));
        }

        function next(index) {
            if (index >= blocks.length) {
                finished();
                return;
            }
            var block = blocks[index];
            $.ajax({
                url: analyzeUrl,
                type: 'POST',
                contentType: 'application/json',
                dataType: 'json',
                data: JSON.stringify($.extend({mode: 'update'}, filters, block.data))
            })
            .done(function(response) {
                $.each(counters, function(name) {
                    sum[name] = (sum[name] || 0) + (response[name] || 0);
                });
                sum.errors = sum.errors.concat(response.errors || []);
                processed += block.inputs.length;
                done += markDone(block, response);
                showProgress();
                next(index + 1);
            })
            .fail(function(xhr) {
                stopped(failMessage(xhr));
            });
        }

        function finished() {
            setUpdating(false);
            $updateLabel.text(ts('Applied %1 of %2 selected items.', {1: processed, 2: total}));
            if (sum.errors.length > 0) {
                CRM.alert(summary(sum) + '<br/>' + sum.errors.join('<br/>'), ts('Update'), 'warning');
            } else {
                CRM.alert(summary(sum), ts('Success'), 'success');
            }
            if (options.onFinished) {
                options.onFinished(sum, helpers);
            }
        }

        function stopped(reason) {
            setUpdating(false);
            var state = ts('Stopped: %1 of %2 selected items are done.', {1: done, 2: total});
            $updateBar.css('background', '#f44336');
            $updateLabel.text(state);
            CRM.alert(
                [escHtml(reason), state, summary(sum),
                    isOpen() ? ts('Finished rows are greyed out, the rest is still selected. Click "Update Items" again to continue with the rest.') : '']
                    .concat(sum.errors).filter(Boolean).join('<br/>'),
                ts('Error'), 'error', {expires: 0}
            );
        }

        $updateArea.show();
        showProgress();
        next(0);
    }

    function summary(sum) {
        var msgs = [];
        $.each(counters, function(name, text) {
            if (sum[name] > 0) msgs.push(text.replace('%1', sum[name]));
        });
        if (sum.errors.length > 0)
            msgs.push(ts('%1 error(s).', {1: sum.errors.length}));
        return msgs.join(' ');
    }

    // Finished rows can not be sent again; rows with an error stay selected. Returns the number of finished rows.
    // The server names the line items that failed ("failed"); any other error can not be told apart, so that all
    // rows it may belong to stay selected.
    function markDone(block, response) {
        var failed = $.map(response.failed || [], String);
        var otherErrors = (response.errors || []).length > failed.length;
        var finished = $.grep(block.inputs, function(input) {
            if (response.failed && input.name === 'viewlist[]') {
                return $.inArray(input.value, failed) < 0;
            }
            return input.name === 'deletelist[]' || !otherErrors;
        });
        $(finished).prop({checked: false, disabled: true}).closest('tr').addClass('done-row');
        return finished.length;
    }
    //endregion
};
