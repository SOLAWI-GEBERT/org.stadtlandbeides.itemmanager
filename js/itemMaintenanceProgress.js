CRM.$(function($) {
    var ts = CRM.ts('org.stadtlandbeides.itemmanager');
    var analyzeUrl = $('#itemmanager-analyze-url').val();
    // Set when the page runs for a single contact ("Update Items" on the contact's dashboard)
    var contactId = parseInt($('#itemmanager-contact-id').val(), 10) || 0;
    var allItems = [];
    var batchSize = 10;
    // Items applied per request; creating an instalment takes longer and counts more
    var updateBlockSize = 50;
    var createWeight = 5;
    var updating = false;
    // Filters of the last analysis; applying uses the same ones, so that exactly the shown changes are made
    var filters = {};
    // Elements of this page: in a popup the script is loaded again each time, and a run that is still
    // active after closing the popup must not touch the new one
    var $startBtn = $('#itemmanager-start-analysis');
    var $updateBtn = $('#itemmanager-update-btn');
    var $selectAll = $('#select_all');
    var $resultsBody = $('#itemmanager-results-body');
    var $updateArea = $('#itemmanager-update-progress-area');
    var $updateBar = $('#itemmanager-update-progress-bar');
    var $updateLabel = $('#itemmanager-update-progress-label');

    function isOpen() {
        return document.contains($startBtn[0]);
    }

    $('#itemmanager-start-analysis').on('click', function(e) {
        e.preventDefault();
        allItems = [];
        filters = getFilters();
        $('#itemmanager-results-area').hide();
        $('#itemmanager-stats-area').hide();
        $updateArea.hide();
        $('#itemmanager-progress-area').show();
        $('#itemmanager-progress-bar').css({'width': '0%', 'background': ''});
        $('#itemmanager-progress-label').text(ts('Starting analysis...'));
        $('#itemmanager-start-analysis').prop('disabled', true);

        runBatch(0);
    });

    // Tag dropdown toggle
    $('#tag-dropdown-toggle').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $('#tag-dropdown-panel').toggle();
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.itemmanager-tag-dropdown').length) {
            $('#tag-dropdown-panel').hide();
        }
    });

    // Update count badge when checkboxes change
    $(document).on('change', '.filter-tag-cb', function() {
        var count = $('.filter-tag-cb:checked').length;
        $('#tag-dropdown-count').text(count > 0 ? count : '');
    });

    // the reason given by the server (e.g. missing permission), else the general message
    function failMessage(xhr) {
        return (xhr.responseJSON && xhr.responseJSON.error_message) || ts('Connection error. Please try again.');
    }

    function getFilters() {
        var excludeTags = [];
        $('.filter-tag-cb:checked').each(function() {
            excludeTags.push($(this).val());
        });
        return {
            filter_sync: $('#filter_sync').is(':checked') ? 1 : 0,
            filter_harmonize: $('#filter_harmonize').is(':checked') ? 1 : 0,
            filter_orphan: $('#filter_orphan').is(':checked') ? 1 : 0,
            date_from: $('#date_from').val(),
            exclude_tag_ids: excludeTags.join(',')
        };
    }

    function runBatch(offset) {
        $.ajax({
            url: analyzeUrl,
            type: 'GET',
            dataType: 'json',
            data: {
                mode: 'analyze',
                offset: offset,
                limit: batchSize,
                filter_sync: filters.filter_sync,
                filter_harmonize: filters.filter_harmonize,
                filter_orphan: filters.filter_orphan,
                date_from: filters.date_from,
                exclude_tag_ids: filters.exclude_tag_ids,
                cid: contactId || undefined
            }
        })
        .done(function(response) {
            if (response.items && response.items.length > 0) {
                allItems = allItems.concat(response.items);
            }

            var pct = response.total > 0
                ? Math.round((response.processed / response.total) * 100)
                : 100;
            $('#itemmanager-progress-bar').css('width', pct + '%');
            $('#itemmanager-progress-label').text(
                contactId ? ts('Analyzing...') : ts('Analyzed %1 of %2 contacts...', {1: response.processed, 2: response.total})
            );

            if (response.done) {
                analysisComplete();
            } else {
                runBatch(response.processed);
            }
        })
        .fail(function(xhr) {
            $('#itemmanager-progress-bar').css({'width': '100%', 'background': '#f44336'});
            $('#itemmanager-progress-label').text(failMessage(xhr));
            $('#itemmanager-start-analysis').prop('disabled', false);
        });
    }

    function analysisComplete() {
        $('#itemmanager-progress-bar').css('width', '100%');
        $('#itemmanager-progress-label').text(ts('Analysis complete.'));
        $('#itemmanager-start-analysis').prop('disabled', false);

        showStatistics();
        renderResults();
    }

    function showStatistics() {
        var stats = {
            totalItems: allItems.length,
            labelChanges: 0,
            priceChanges: 0,
            dateChanges: 0,
            orphans: 0,
            missingInstalments: 0,
            contactCount: 0
        };

        var contactSet = {};
        for (var i = 0; i < allItems.length; i++) {
            var item = allItems[i];
            contactSet[item.contact_id] = true;
            if (item.update_label) stats.labelChanges++;
            if (item.update_price) stats.priceChanges++;
            if (item.update_date) stats.dateChanges++;
            if (item.empty_relation_id) stats.orphans++;
            if (item.missing_contribution) stats.missingInstalments++;
        }
        stats.contactCount = Object.keys(contactSet).length;

        var html = '<table class="report-layout">' +
            (contactId ? '' : '<tr><td><strong>' + ts('Affected contacts') + '</strong></td><td>' + stats.contactCount + '</td></tr>') +
            '<tr><td><strong>' + ts('Total affected items') + '</strong></td><td>' + stats.totalItems + '</td></tr>' +
            '<tr><td><strong>' + ts('Label changes') + '</strong></td><td>' + stats.labelChanges + '</td></tr>' +
            '<tr><td><strong>' + ts('Price changes') + '</strong></td><td>' + stats.priceChanges + '</td></tr>' +
            '<tr><td><strong>' + ts('Date changes') + '</strong></td><td>' + stats.dateChanges + '</td></tr>' +
            '<tr><td><strong>' + ts('Orphaned relations') + '</strong></td><td>' + stats.orphans + '</td></tr>' +
            '<tr><td><strong>' + ts('Missing instalments') + '</strong></td><td>' + stats.missingInstalments + '</td></tr>' +
            '</table>';

        $('#itemmanager-stats-content').html(html);
        $('#itemmanager-stats-area').show();
    }

    function renderResults() {
        $selectAll.prop('checked', false);
        if (allItems.length === 0) {
            $('#itemmanager-results-body').html(
                '<tr><td colspan="' + (contactId ? 9 : 11) + '" class="help">' +
                ts('No items found that need updating. Try different filter options.') +
                '</td></tr>'
            );
            $('#itemmanager-results-area').show();
            $('#itemmanager-update-btn').hide();
            return;
        }

        var html = '';
        for (var i = 0; i < allItems.length; i++) {
            var item = allItems[i];

            if (item.missing_contribution) {
                html += '<tr class="' + (i % 2 === 0 ? 'odd-row' : 'even-row') + ' orphan-row">' +
                    '<td>' + gapCheckbox(item) + '</td>' +
                    '<td>' + escHtml(item.change_date || '') + '</td>' +
                    contactCells(item, false) +
                    '<td>' + escHtml(item.member_name || '') + '</td>' +
                    gapCells(item) +
                    '<td><span class="orphan-error">' + escHtml(item.change_error || '') + '</span></td>' +
                    '</tr>';
                continue;
            }

            if (item.empty_relation_id) {
                html += '<tr class="' + (i % 2 === 0 ? 'odd-row' : 'even-row') + ' orphan-row">' +
                    '<td><label class="orphan-delete-label">' +
                        '<input type="checkbox" name="deletelist[]" value="' + item.empty_relation_id + '"/>' +
                        ' ' + ts('Delete') + '</label></td>' +
                    '<td>&mdash;</td>' +
                    contactCells(item, false) +
                    '<td>' + escHtml(item.member_name || '') + '</td>' +
                    '<td>&mdash;</td>' +
                    '<td>&mdash;</td>' +
                    '<td>&mdash;</td>' +
                    '<td>&mdash;</td>' +
                    '<td>&mdash;</td>' +
                    '<td><span class="orphan-error">' + escHtml(item.change_error || '') + '</span></td>' +
                    '</tr>';
                continue;
            }

            html += '<tr class="' + (i % 2 === 0 ? 'odd-row' : 'even-row') + '">';
            html += '<td><input type="checkbox" name="viewlist[]" value="' + item.line_id + '"/></td>';

            // Date
            if (item.update_date) {
                html += '<td><span class="changed_data">' + escHtml(item.contrib_date) +
                    '<br/>' + ts('change to') + '<br/>' + escHtml(item.change_date) + '</span></td>';
            } else {
                html += '<td>' + escHtml(item.contrib_date || '') + '</td>';
            }

            // Contact and tags (not shown for a single contact)
            html += contactCells(item, true);

            // Membership
            html += '<td>' + escHtml(item.member_name || '') + '</td>';

            // Item label
            if (item.update_label) {
                html += '<td><span class="changed_data">' + escHtml(item.item_label || '') +
                    '<br/>' + ts('change to') + '<br/>' + escHtml(item.change_label || '') + '</span></td>';
            } else {
                html += '<td>' + escHtml(item.item_label || '') + '</td>';
            }

            html += '<td>' + escHtml(item.item_quantity || '') + '</td>';

            // Price
            if (item.update_price) {
                html += '<td><span class="changed_data">' + formatMoney4(item.item_price) +
                    '<br/>' + ts('change to') + '<br/>' + formatMoney4(item.change_price) + '</span></td>';
                html += '<td><span class="changed_data">' + formatMoney4(item.item_total) +
                    '<br/>' + ts('change to') + '<br/>' + formatMoney4(item.change_total) + '</span></td>';
                html += '<td><span class="changed_data">' + formatMoney4(item.item_tax) +
                    '<br/>' + ts('change to') + '<br/>' + formatMoney4(item.change_tax) + '</span></td>';
            } else {
                html += '<td>' + formatMoney4(item.item_price) + '</td>';
                html += '<td>' + formatMoney4(item.item_total) + '</td>';
                html += '<td>' + formatMoney4(item.item_tax) + '</td>';
            }

            html += '<td><span class="changed_data">' + escHtml(item.change_error || '') + '</span></td>';
            html += '</tr>';
        }

        $('#itemmanager-results-body').html(html);
        $('#itemmanager-results-area').show();
        $('#itemmanager-update-btn').show();
    }

    // Select all
    $('#select_all').on('change', function() {
        var checked = $(this).is(':checked');
        $('input[name="viewlist[]"], input[name="deletelist[]"], input[name="createlist[]"]').not(':disabled').prop('checked', checked);
    });

    // Update button
    $('#itemmanager-update-btn').on('click', function(e) {
        e.preventDefault();

        var $selected = $resultsBody.find(
            'input[name="createlist[]"]:checked, input[name="deletelist[]"]:checked, input[name="viewlist[]"]:checked'
        ).not(':disabled');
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

    // Split the selection into requests: missing instalments first, then orphans, then line items
    function buildBlocks($selected) {
        var blocks = [];
        var weight = updateBlockSize;
        $.each(['createlist', 'deletelist', 'viewlist'], function(_, list) {
            $selected.filter('[name="' + list + '[]"]').each(function() {
                var itemWeight = list === 'createlist' ? createWeight : 1;
                if (weight + itemWeight > updateBlockSize) {
                    blocks.push({createlist: [], deletelist: [], viewlist: [], inputs: []});
                    weight = 0;
                }
                var block = blocks[blocks.length - 1];
                block[list].push(list === 'createlist' ? JSON.parse($(this).val()) : $(this).val());
                block.inputs.push(this);
                weight += itemWeight;
            });
        });
        return blocks;
    }

    // Apply the blocks one after the other; stops at the first request that fails
    function applyBlocks(blocks, total) {
        var sum = {updated: 0, deleted: 0, created: 0, errors: []};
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
                data: JSON.stringify({
                    mode: 'update',
                    filter_sync: filters.filter_sync,
                    filter_harmonize: filters.filter_harmonize,
                    viewlist: block.viewlist,
                    deletelist: block.deletelist,
                    createlist: block.createlist,
                    cid: contactId || undefined
                })
            })
            .done(function(response) {
                sum.updated += response.updated;
                sum.deleted += response.deleted;
                sum.created += response.created;
                sum.errors = sum.errors.concat(response.errors);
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
            // Single contact: show what is left right away (a full run over all contacts is too slow for that)
            if (contactId && isOpen()) {
                $startBtn.trigger('click');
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
        if (sum.updated > 0)
            msgs.push(ts('%1 item(s) updated.', {1: sum.updated}));
        if (sum.deleted > 0)
            msgs.push(ts('%1 orphan(s) deleted.', {1: sum.deleted}));
        if (sum.created > 0)
            msgs.push(ts('%1 instalment(s) created.', {1: sum.created}));
        if (sum.errors.length > 0)
            msgs.push(ts('%1 error(s).', {1: sum.errors.length}));
        return msgs.join(' ');
    }

    // Finished rows can not be sent again; rows with an error stay selected. Returns the number of finished rows.
    function markDone(block, response) {
        var failed = $.map(response.failed, String);
        var createFailed = response.errors.length > failed.length;
        var finished = $.grep(block.inputs, function(input) {
            return input.name === 'viewlist[]' ? $.inArray(input.value, failed) < 0 : !(input.name === 'createlist[]' && createFailed);
        });
        $(finished).prop({checked: false, disabled: true}).closest('tr').addClass('done-row');
        return finished.length;
    }

    function contactCells(item, withLink) {
        if (contactId) return '';
        var name = escHtml(item.display_name || '');
        if (withLink) {
            name = '<a href="' + CRM.url('civicrm/contact/view', {reset: 1, cid: item.contact_id}) + '" target="_blank">' + name + '</a>';
        }
        return '<td>' + name + '</td><td>' + renderTags(item.tags) + '</td>';
    }

    function renderTags(tags) {
        if (!tags || tags.length === 0) return '';
        var html = '';
        for (var i = 0; i < tags.length; i++) {
            html += '<span class="itemmanager-tag">' + escHtml(tags[i].label || '') + '</span>';
        }
        return html;
    }

    // values of the line items a missing instalment would get, one per line
    function gapLines(item, format) {
        return (item.missing_contribution.lines || []).map(format).join('<br/>') || '&mdash;';
    }

    function gapCells(item) {
        return '<td>' + gapLines(item, function(l) { return escHtml(l.label || ''); }) + '</td>' +
            '<td>' + gapLines(item, function(l) { return escHtml(l.qty); }) + '</td>' +
            '<td>' + gapLines(item, function(l) { return formatMoney4(l.unit_price); }) + '</td>' +
            '<td>' + gapLines(item, function(l) { return formatMoney4(l.line_total); }) + '</td>' +
            '<td>' + gapLines(item, function(l) { return formatMoney4(l.tax_amount); }) + '</td>';
    }

    // checkbox to create a missing instalment; none if the plan has no instalment to copy
    function gapCheckbox(item) {
        var gap = item.missing_contribution;
        if (!gap.lines || gap.lines.length === 0) return '&mdash;';
        var value = JSON.stringify({contact_id: gap.contact_id, recur_id: gap.recur_id, expected_date: gap.expected_date});
        return '<label class="orphan-delete-label"><input type="checkbox" name="createlist[]" value="' + escHtml(value).replace(/"/g, '&quot;') + '"/> ' +
            ts('Create') + '</label>';
    }

    function formatMoney4(val) {
        var n = parseFloat(val);
        return isNaN(n) ? '0.0000' : n.toFixed(4);
    }

    function escHtml(str) {
        if (!str && str !== 0) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(String(str)));
        return div.innerHTML;
    }
});
