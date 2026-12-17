/*
 * AI assistant of the SEPA payment assignment (Itemmanager, administration).
 *
 * A chat next to the table of all members. The server talks to the AI service;
 * the answer can carry proposals (instalments to link with SEPA payments). They
 * are listed here and only booked when the user confirms them. All amounts come
 * from the server.
 */
CRM.$(function($) {
    var $page = $('.im-sepa-all');
    var url = $page.data('assistant-url');
    if (!$page.length || !url) {
        return;
    }
    // set by js/sepaLinkAll.js when the page is ready; the order of the two scripts is not fixed
    function api() {
        return $page.data('imSepaAll');
    }
    var APPLY_BATCH = 5;
    var history = [];       // [{role, content}] of this conversation
    var proposals = {};     // key -> proposal
    var nextKey = 1;
    var busy = false;

    function esc(text) {
        return $('<div>').text(text === null || text === undefined ? '' : text).html();
    }

    function day(date) {
        return date ? CRM.utils.formatDate(date) : '';
    }

    // [[contact:12]] -> name of the contact, as far as the page knows it
    function withNames(text) {
        var contacts = api().contacts();
        return esc(text).replace(/\[\[contact:(\d+)\]\]/g, function(match, id) {
            var name = contacts[id] ? contacts[id].name : ts('Contact %1', {1: id});
            return '<a href="' + $page.data('contact-url') + '&cid=' + id + '" target="_blank">' + esc(name) + '</a>';
        });
    }

    function say(role, html) {
        var $msg = $('<div class="im-sepa-ai-msg"></div>').addClass(role).html(html);
        $('#im-sepa-ai-log').append($msg);
        $('#im-sepa-ai-log').scrollTop($('#im-sepa-ai-log')[0].scrollHeight);
        return $msg;
    }

    function setBusy(state) {
        busy = state;
        $('#im-sepa-ai-send, #im-sepa-ai-review, #im-sepa-ai-apply').prop('disabled', state);
        $('#im-sepa-ai').attr('data-busy', state ? '1' : null);
    }

    // ---------------------------------------------------------------- chat

    $('#im-sepa-ai-toggle').on('click', function() {
        $('#im-sepa-ai').toggle();
        if ($('#im-sepa-ai').is(':visible')) {
            $('#im-sepa-ai-message').trigger('focus');
        }
    });

    function send(message) {
        message = $.trim(message);
        if (!message || busy) {
            return;
        }
        var filters = api().filters();
        var scope = {};
        if (api().analysed()) {
            $.each(api().contacts(), function(id, contact) {
                scope[id] = contact.summary.state;
            });
        }
        say('user', esc(message));
        var $wait = say('waiting', esc(ts('The assistant is working...')));
        setBusy(true);
        $.ajax({
            url: url,
            type: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            timeout: 600000,
            data: JSON.stringify({
                action: 'chat',
                fid: filters.fid,
                month_from: filters.month_from,
                month_to: filters.month_to,
                scope: scope,
                selected: api().selected(),
                history: history,
                message: message
            })
        })
        .done(function(response) {
            history.push({role: 'user', content: message});
            if (response.error) {
                say('error', esc(response.error));
            }
            if (response.reply) {
                history.push({role: 'assistant', content: response.reply});
                say('assistant', withNames(response.reply));
            }
            addProposals(response.proposals || []);
        })
        .fail(function(xhr, status, error) {
            var response = xhr && xhr.responseJSON;
            say('error', esc(response && response.error ? response.error
                : ts('The server did not answer the request (%1).', {1: (xhr && xhr.status ? xhr.status + ' ' : '') + (error || status || '')})));
        })
        .always(function() {
            $wait.remove();
            setBusy(false);
        });
    }

    $('#im-sepa-ai-send').on('click', function() {
        var $input = $('#im-sepa-ai-message');
        send($input.val());
        $input.val('');
    });
    $('#im-sepa-ai-message').on('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            $('#im-sepa-ai-send').trigger('click');
        }
    });
    $('#im-sepa-ai-review').on('click', function() {
        if (!api().analysed()) {
            say('error', esc(ts('Please start the analysis first.')));
            return;
        }
        send(api().selected().length
            ? ts('Propose links for the contacts I have selected.')
            : ts('Propose links for the contacts in state "review".'));
    });
    $('#im-sepa-ai-clear').on('click', function() {
        history = [];
        $('#im-sepa-ai-log').empty();
    });

    // ---------------------------------------------------------------- proposals

    function steps(proposal, side) {
        var seen = {};
        var html = [];
        $.each(proposal.steps, function(i, step) {
            var id = step[side + '_id'];
            if (!seen[id]) {
                seen[id] = true;
                html.push('<span class="im-sepa-ai-step">' + esc(day(step[side + '_date'])) + ' (#' + id + ')</span>');
            }
        });
        return html.join('<br/>');
    }

    function addProposals(list) {
        $.each(list, function(i, proposal) {
            var key = nextKey++;
            proposals[key] = proposal;
            $('#im-sepa-ai-body').append(
                '<tr data-key="' + key + '" data-contact="' + proposal.contact_id + '">' +
                '<td><input type="checkbox" class="im-sepa-ai-select" checked /></td>' +
                '<td><a href="' + $page.data('contact-url') + '&cid=' + proposal.contact_id + '" target="_blank">' + esc(proposal.name) + '</a></td>' +
                '<td>' + steps(proposal, 'rate') + '</td>' +
                '<td>' + steps(proposal, 'sdd') + '</td>' +
                '<td class="num">' + CRM.formatMoney(proposal.amount) + '</td>' +
                '<td>' + esc(proposal.reason) + '</td>' +
                '<td class="im-sepa-ai-result"></td>' +
                '</tr>');
        });
        refreshProposals();
    }

    function openRows() {
        return $('#im-sepa-ai-body tr').not('.done');
    }

    function refreshProposals() {
        var total = $('#im-sepa-ai-body tr').length;
        var selected = openRows().find('.im-sepa-ai-select:checked').length;
        $('#im-sepa-ai-proposals').toggle(total > 0);
        $('#im-sepa-ai-count').text(total);
        $('#im-sepa-ai-selected').text(selected);
        $('#im-sepa-ai-apply').prop('disabled', busy || selected === 0);
    }

    $('#im-sepa-ai-body').on('change', '.im-sepa-ai-select', refreshProposals);
    $('#im-sepa-ai-select-all').on('change', function() {
        openRows().find('.im-sepa-ai-select').prop('checked', this.checked);
        refreshProposals();
    });
    $('#im-sepa-ai-discard').on('click', function() {
        proposals = {};
        $('#im-sepa-ai-body').empty();
        refreshProposals();
    });

    $('#im-sepa-ai-apply').on('click', function() {
        var keys = openRows().filter(function() {
            return $(this).find('.im-sepa-ai-select').is(':checked');
        }).map(function() { return $(this).data('key'); }).get();
        if (!keys.length || busy) {
            return;
        }
        var filters = api().filters();
        var total = {linked: 0, errors: 0};
        setBusy(true);

        function next(offset) {
            if (offset >= keys.length) {
                setBusy(false);
                refreshProposals();
                CRM.alert(ts('%1 payment(s) linked.', {1: total.linked}), ts('SEPA payment relation added'),
                    total.linked ? 'success' : 'info');
                if (total.errors) {
                    CRM.alert(ts('%1 proposal(s) could not be linked; see the list.', {1: total.errors}),
                        ts('SEPA payment relation'), 'error');
                }
                return;
            }
            var batch = keys.slice(offset, offset + APPLY_BATCH);
            $.ajax({
                url: url,
                type: 'POST',
                contentType: 'application/json',
                dataType: 'json',
                data: JSON.stringify({
                    action: 'apply',
                    fid: filters.fid,
                    proposals: $.map(batch, function(key) {
                        var p = proposals[key];
                        return {contact_id: p.contact_id, rate_ids: p.rate_ids, sdd_ids: p.sdd_ids};
                    })
                })
            })
            .done(function(response) {
                $.each(response.results || [], function(i, result) {
                    var $row = $('#im-sepa-ai-body tr[data-key="' + batch[i] + '"]');
                    if (result.errors && result.errors.length) {
                        total.errors++;
                        $row.addClass('failed').find('.im-sepa-ai-result').text(result.errors.join(' '));
                    }
                    if (result.linked) {
                        total.linked += result.linked;
                        $row.removeClass('failed').addClass('done').find('.im-sepa-ai-result').text(ts('linked'));
                        $row.find('.im-sepa-ai-select').prop('checked', false).prop('disabled', true);
                    }
                    api().refreshContact(result.contact_id);
                });
            })
            .fail(function(xhr, status, error) {
                var response = xhr && xhr.responseJSON;
                var message = response && response.error ? response.error : (error || status);
                $.each(batch, function(i, key) {
                    total.errors++;
                    $('#im-sepa-ai-body tr[data-key="' + key + '"]').addClass('failed').find('.im-sepa-ai-result').text(message);
                });
            })
            .always(function() {
                next(offset + APPLY_BATCH);
            });
        }
        next(0);
    });
});
