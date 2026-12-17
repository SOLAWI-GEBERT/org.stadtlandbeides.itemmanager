/*
 * SEPA payment assignment for all members (Itemmanager, administration).
 *
 * Asks the server for the figures of the contacts in batches, shows one row per
 * contact, and sends the selected contacts back to be linked or unlinked. All
 * figures come from CRM_Itemmanager_Service_SepaLink; nothing is computed here.
 */
CRM.$(function($) {
    var $page = $('.im-sepa-all');
    if (!$page.length) {
        return;
    }
    var stubUrl = $page.data('stub-url');
    var sectionUrl = $page.data('section-url');
    var contactUrl = $page.data('contact-url');
    var ANALYZE_BATCH = 10;
    var ACTION_BATCH = 5;
    var STATES = {
        linkable: ts('Linkable'),
        review: ts('Review'),
        open: ts('Open without SEPA'),
        done: ts('Done')
    };

    var contacts = {};      // id -> {id, name, tags, summary}
    var order = [];         // ids in the order of the table
    var filters = null;     // filters of the running or last analysis
    var stateFilter = 'all';
    var runId = 0;

    function readFilters() {
        return {
            fid: $('#im-sepa-all-fid').val(),
            month_from: $('#im-sepa-all-from').val(),
            month_to: $('#im-sepa-all-to').val(),
            exclude_tag_ids: $('.im-sepa-all-tagfilter:checked').map(function() { return this.value; }).get().join(',')
        };
    }

    function money(amount) {
        return CRM.formatMoney(amount);
    }

    function esc(text) {
        return $('<div>').text(text === null || text === undefined ? '' : text).html();
    }

    // ---------------------------------------------------------------- analysis

    $('#im-sepa-all-start').on('click', function() {
        filters = readFilters();
        if (!filters.fid) {
            return;
        }
        contacts = {};
        order = [];
        runId++;
        $('#im-sepa-all-body').empty();
        $('#im-sepa-all-results').hide();
        $('#im-sepa-all-progress').show();
        $('#im-sepa-all-bar').css('width', '0%');
        $('#im-sepa-all-progress-label').text(ts('Starting analysis...'));
        $(this).prop('disabled', true);
        analyze(0, runId);
    });

    function analyze(offset, run) {
        $.ajax({
            url: stubUrl,
            type: 'GET',
            dataType: 'json',
            data: $.extend({offset: offset, limit: ANALYZE_BATCH}, filters)
        })
        .done(function(response) {
            if (run !== runId) {
                return;
            }
            $.each(response.contacts || [], function(i, contact) {
                contacts[contact.id] = contact;
                order.push(contact.id);
            });
            var pct = response.total > 0 ? Math.round(response.processed / response.total * 100) : 100;
            $('#im-sepa-all-bar').css('width', pct + '%');
            $('#im-sepa-all-progress-label').text(ts('%1 of %2 contacts analysed', {1: response.processed, 2: response.total}));
            if (response.done) {
                finishAnalysis(response.total);
            }
            else {
                analyze(offset + ANALYZE_BATCH, run);
            }
        })
        .fail(function(xhr, status, error) {
            $('#im-sepa-all-progress-label').text(ts('The analysis failed: %1', {1: error || status}));
            $('#im-sepa-all-start').prop('disabled', false);
        });
    }

    function finishAnalysis(total) {
        order.sort(function(a, b) {
            return contacts[a].name.localeCompare(contacts[b].name);
        });
        $('#im-sepa-all-progress-label').text(ts('Analysis complete: %1 contacts checked, %2 with instalments or SEPA payments.',
            {1: total, 2: order.length}));
        $('#im-sepa-all-start').prop('disabled', false);
        $('#im-sepa-all-progress').attr('data-done', runId);
        var html = '';
        $.each(order, function(i, id) {
            html += rowHtml(contacts[id]);
        });
        $('#im-sepa-all-body').html(html);
        $('#im-sepa-all-results').show();
        refreshView();
    }

    // ---------------------------------------------------------------- table

    function cell(count, amount) {
        if (!count) {
            return '<td class="num zero">–</td>';
        }
        return '<td class="num">' + count + ' · ' + money(amount) + '</td>';
    }

    function rowCells(contact) {
        var s = contact.summary;
        var tags = $.map(contact.tags || [], function(tag) {
            return '<span class="im-sepa-all-tag">' + esc(tag.label) + '</span>';
        }).join('');
        return '<td><input type="checkbox" class="im-sepa-all-select" value="' + contact.id + '"/></td>' +
            '<td><a href="' + contactUrl + '&cid=' + contact.id + '" target="_blank">' + esc(contact.name) + '</a></td>' +
            '<td>' + tags + '</td>' +
            '<td><span class="im-sepa-all-state state-' + s.state + '">' + esc(STATES[s.state] || s.state) + '</span></td>' +
            cell(s.exact_rows, s.exact_amount) +
            cell(s.differ_rows, s.differ_amount) +
            cell(s.open_rows, s.open_amount) +
            cell(s.free_sdds, s.free_amount) +
            cell(s.linked_rows, s.linked_amount) +
            '<td><a href="#" class="im-sepa-all-details" title="' + esc(ts('Show the instalments and SEPA payments of this contact')) + '">' +
            '<i class="crm-i fa-caret-right"></i> ' + esc(ts('Details')) + '</a></td>';
    }

    function rowHtml(contact) {
        return '<tr class="im-sepa-all-row" data-contact="' + contact.id + '" data-state="' + contact.summary.state +
            '" data-name="' + esc(contact.name.toLowerCase()) + '">' + rowCells(contact) + '</tr>';
    }

    function updateRow(contact) {
        contacts[contact.id] = contact;
        var $row = $('.im-sepa-all-row[data-contact="' + contact.id + '"]');
        var checked = $row.find('.im-sepa-all-select').is(':checked');
        var open = $row.find('.im-sepa-all-details').hasClass('open');
        $row.attr('data-state', contact.summary.state).html(rowCells(contact));
        $row.find('.im-sepa-all-select').prop('checked', checked);
        if (open) {
            $row.find('.im-sepa-all-details').addClass('open').find('i').removeClass('fa-caret-right').addClass('fa-caret-down');
        }
    }

    // figures of the chips and the totals, and which rows are shown
    function refreshView() {
        var counts = {all: 0, linkable: 0, review: 0, open: 0, done: 0};
        var totals = {exact: [0, 0], differ: [0, 0], open: [0, 0], free: [0, 0], linked: [0, 0]};
        $.each(order, function(i, id) {
            var s = contacts[id].summary;
            counts.all++;
            counts[s.state] = (counts[s.state] || 0) + 1;
            totals.exact[0] += s.exact_rows; totals.exact[1] += s.exact_amount;
            totals.differ[0] += s.differ_rows; totals.differ[1] += s.differ_amount;
            totals.open[0] += s.open_rows; totals.open[1] += s.open_amount;
            totals.free[0] += s.free_sdds; totals.free[1] += s.free_amount;
            totals.linked[0] += s.linked_rows; totals.linked[1] += s.linked_amount;
        });
        $.each(counts, function(state, count) {
            $('.im-sepa-all-chip .count[data-count="' + state + '"]').text(count);
        });
        $.each(totals, function(key, total) {
            $('.im-sepa-all-totals td[data-total="' + key + '"]').attr('data-count', total[0])
                .text(total[0] + ' · ' + money(total[1]));
        });

        var search = $.trim($('#im-sepa-all-search').val()).toLowerCase();
        var shown = 0;
        $('.im-sepa-all-row').each(function() {
            var $row = $(this);
            var visible = (stateFilter === 'all' || $row.attr('data-state') === stateFilter) &&
                (!search || String($row.attr('data-name')).indexOf(search) !== -1);
            $row.toggle(visible);
            $row.next('.im-sepa-all-detail').toggle(visible);
            if (!visible) {
                // what is not shown is not changed
                $row.find('.im-sepa-all-select').prop('checked', false);
            }
            shown += visible ? 1 : 0;
        });
        $('#im-sepa-all-empty').toggle(shown === 0);
        refreshSelection();
    }

    function selectedIds() {
        return $('.im-sepa-all-select:checked').map(function() { return parseInt(this.value, 10); }).get();
    }

    function refreshSelection() {
        var count = selectedIds().length;
        var visible = $('.im-sepa-all-row:visible').length;
        $('.im-sepa-all-selected').text(count);
        $('#im-sepa-all-link, #im-sepa-all-unlink').prop('disabled', count === 0);
        $('#im-sepa-all-select-all').prop('checked', visible > 0 && count === visible);
    }

    $page.on('click', '.im-sepa-all-chip', function() {
        stateFilter = $(this).data('state');
        $('.im-sepa-all-chip').removeClass('active');
        $(this).addClass('active');
        refreshView();
    });
    $('#im-sepa-all-search').on('input', refreshView);
    $page.on('change', '.im-sepa-all-select', refreshSelection);
    $('#im-sepa-all-select-all').on('change', function() {
        $('.im-sepa-all-row:visible .im-sepa-all-select').prop('checked', this.checked);
        refreshSelection();
    });

    // tags to exclude
    $('#im-sepa-all-tags-toggle').on('click', function(e) {
        e.stopPropagation();
        $('#im-sepa-all-tags-panel').toggle();
    });
    $(document).on('click', function(e) {
        if (!$(e.target).closest('.im-sepa-all .itemmanager-tag-dropdown').length) {
            $('#im-sepa-all-tags-panel').hide();
        }
    });
    $page.on('change', '.im-sepa-all-tagfilter', function() {
        var count = $('.im-sepa-all-tagfilter:checked').length;
        $('#im-sepa-all-tags-count').text(count > 0 ? count : '');
    });

    // ---------------------------------------------------------------- actions on the selection

    $('#im-sepa-all-link').on('click', function() {
        runAction('link', selectedIds());
    });

    $('#im-sepa-all-unlink').on('click', function() {
        var ids = selectedIds();
        CRM.confirm({
            title: ts('Unlink SEPA payments'),
            message: ts('Remove the SEPA links of %1 contact(s) in the chosen months? The instalments are open again afterwards.', {1: ids.length})
        }).on('crmConfirm:yes', function() {
            runAction('unlink', ids);
        });
    });

    function runAction(action, ids) {
        if (!ids.length || !filters) {
            return;
        }
        var total = {linked: 0, unlinked: 0, contacts: ids.length, errors: []};
        var exact = $('#im-sepa-all-exact').is(':checked') ? 1 : 0;
        $('#im-sepa-all-link, #im-sepa-all-unlink, #im-sepa-all-start').prop('disabled', true);
        $page.attr('data-busy', '1');
        $('#im-sepa-all-progress-label').text(ts('Working...'));
        $('#im-sepa-all-bar').css('width', '0%');

        function next(offset) {
            if (offset >= ids.length) {
                finishAction(action, total);
                return;
            }
            var batch = ids.slice(offset, offset + ACTION_BATCH);
            $.each(batch, function(i, id) {
                $('.im-sepa-all-row[data-contact="' + id + '"]').addClass('busy');
            });
            $.ajax({
                url: stubUrl,
                type: 'POST',
                contentType: 'application/json',
                dataType: 'json',
                data: JSON.stringify({
                    action: action,
                    fid: filters.fid,
                    month_from: filters.month_from,
                    month_to: filters.month_to,
                    exact: exact,
                    contacts: batch
                })
            })
            .done(function(response) {
                $.each(response.results || [], function(i, result) {
                    total.linked += result.linked || 0;
                    total.unlinked += result.unlinked || 0;
                    var name = contacts[result.id] ? contacts[result.id].name : result.id;
                    $.each(result.errors || [], function(j, message) {
                        total.errors.push(name + ': ' + message);
                    });
                    if (result.contact) {
                        updateRow(result.contact);
                        reloadDetail(result.id);
                    }
                });
                $.each(response.errors || [], function(i, message) {
                    total.errors.push(message);
                });
            })
            .fail(function(xhr, status, error) {
                var response = xhr && xhr.responseJSON;
                total.errors.push(response && response.errors && response.errors.length
                    ? response.errors.join(' ')
                    : ts('The server did not answer the request (%1). Please run the analysis again.',
                        {1: (xhr && xhr.status ? xhr.status + ' ' : '') + (error || status || '')}));
            })
            .always(function() {
                $('.im-sepa-all-row').removeClass('busy');
                $('#im-sepa-all-bar').css('width', Math.round(Math.min(offset + ACTION_BATCH, ids.length) / ids.length * 100) + '%');
                next(offset + ACTION_BATCH);
            });
        }
        next(0);
    }

    function finishAction(action, total) {
        $page.removeAttr('data-busy');
        $('#im-sepa-all-start').prop('disabled', false);
        $('#im-sepa-all-progress-label').text('');
        if (action === 'link') {
            CRM.alert(ts('%1 payment(s) linked for %2 contact(s).', {1: total.linked, 2: total.contacts}),
                ts('SEPA payment relation added'), total.linked ? 'success' : 'info');
        }
        else {
            CRM.alert(ts('%1 payment(s) removed for %2 contact(s).', {1: total.unlinked, 2: total.contacts}),
                ts('SEPA payment relation deleted'), total.unlinked ? 'success' : 'info');
        }
        if (total.errors.length) {
            CRM.alert($.map(total.errors, esc).join('<br/>'), ts('SEPA payment relation'), 'error');
        }
        refreshView();
    }

    // ---------------------------------------------------------------- details of one contact

    $page.on('click', '.im-sepa-all-details', function(e) {
        e.preventDefault();
        var $link = $(this);
        var $row = $link.closest('tr');
        var id = $row.data('contact');
        if ($link.hasClass('open')) {
            $row.next('.im-sepa-all-detail').remove();
            $link.removeClass('open').find('i').removeClass('fa-caret-down').addClass('fa-caret-right');
            return;
        }
        $link.addClass('open').find('i').removeClass('fa-caret-right').addClass('fa-caret-down');
        // same markup as the dialog of one contact, so that js/sepaLink.js serves it
        var url = sectionUrl + '&cid=' + id + '&fid=' + filters.fid +
            '&month_from=' + encodeURIComponent(filters.month_from || '') + '&month_to=' + encodeURIComponent(filters.month_to || '');
        var $detail = $('<tr class="im-sepa-all-detail" data-contact="' + id + '"><td colspan="10">' +
            '<div class="im-sepa-accordion"><div class="crm-accordion-header loaded"></div>' +
            '<div class="crm-accordion-body"><div class="im-sepa-target"></div></div></div></td></tr>');
        $detail.find('.crm-accordion-header').attr('data-url', url).data('url', url);
        $row.after($detail);
        var first = true;
        $detail.find('.im-sepa-target').on('crmLoad.imSepaAll', function(event) {
            if (event.target !== this) {
                return;
            }
            // loaded again after an action in the details: the figures of the row have changed
            if (!first) {
                refreshContact(id);
            }
            first = false;
        });
        CRM.loadPage(url + '&filteropen=0&filterfuture=0', {target: $detail.find('.im-sepa-target')});
    });

    function reloadDetail(id) {
        var $detail = $('.im-sepa-all-detail[data-contact="' + id + '"]');
        if ($detail.length) {
            CRM.loadPage($detail.find('.crm-accordion-header').data('url') + '&filteropen=0&filterfuture=0',
                {target: $detail.find('.im-sepa-target')});
        }
    }

    // for js/sepaAssistant.js: what the page has analysed, and a way to refresh a contact
    $page.data('imSepaAll', {
        filters: function() { return filters || readFilters(); },
        analysed: function() { return filters !== null && order.length > 0; },
        contacts: function() { return contacts; },
        selected: selectedIds,
        refreshContact: function(id) {
            if (contacts[id]) {
                refreshContact(id);
                reloadDetail(id);
            }
        }
    });

    function refreshContact(id) {
        $.ajax({
            url: stubUrl,
            type: 'GET',
            dataType: 'json',
            data: {cid: id, fid: filters.fid, month_from: filters.month_from, month_to: filters.month_to}
        }).done(function(response) {
            if (response.contacts && response.contacts.length) {
                updateRow(response.contacts[0]);
                refreshView();
            }
        });
    }
});
