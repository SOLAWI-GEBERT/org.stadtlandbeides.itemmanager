/*
 * SEPA payment assignment (Itemmanager).
 *
 * The page only shows what the server computed (CRM_Itemmanager_Service_SepaLink) and
 * sends the user's choice back as ids. After every action, and whenever a filter
 * changes, the section is loaded again.
 */
CRM.$(function($) {
    // the dialog can be opened several times in one page: bind once
    if (window.itemmanagerSepaLinkBound) {
        return;
    }
    window.itemmanagerSepaLinkBound = true;

    function filterQuery() {
        return 'filteropen=' + ($('#SEPAFilterOpen').is(':checked') ? 1 : 0) +
            '&filterfuture=' + ($('#SEPAFilterPast').is(':checked') ? 1 : 0);
    }

    function loadSection($header) {
        var $target = $header.next('.crm-accordion-body').find('.im-sepa-target').first();
        $header.addClass('loaded');
        CRM.loadPage($header.data('url') + '&' + filterQuery(), {target: $target});
    }

    function reloadSection($section) {
        loadSection($section.closest('.im-sepa-accordion').children('.crm-accordion-header'));
    }

    // a section is loaded when it is opened for the first time
    $('body').on('click', '.im-sepa-accordion > .crm-accordion-header', function() {
        if (!$(this).hasClass('loaded')) {
            loadSection($(this));
        }
    });

    // filters apply to every section that is already loaded
    $('body').on('change', '#SEPAFilterOpen, #SEPAFilterPast', function() {
        $('.im-sepa-accordion > .crm-accordion-header.loaded').each(function() {
            loadSection($(this));
        });
    });

    /**
     * Run one action on the server, report the result, show the section anew.
     */
    function run($section, action, data) {
        if ($section.data('busy')) {
            return;
        }
        $section.data('busy', true);
        $section.find('.im-sepa-busy').show();
        $section.find('input, a.im-sepa-cross').prop('disabled', true);

        var url = CRM.url('civicrm/sepastub');

        $.ajax({
            url: url,
            type: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify($.extend({
                action: action,
                cid: $section.data('contact'),
                fid: $section.data('financial')
            }, data || {}))
        })
        .done(function(result) {
            report(result);
        })
        .fail(function(xhr, status, error) {
            var result = xhr && xhr.responseJSON;
            if (result && result.errors) {
                report(result);
                return;
            }
            CRM.alert(ts('The server did not answer the request (%1). Please check the payments.',
                {1: (xhr && xhr.status ? xhr.status + ' ' : '') + (error || status || '')}),
                ts('SEPA payment relation'), 'error');
        })
        .always(function() {
            $section.data('busy', false);
            reloadSection($section);
        });
    }

    function report(result) {
        if (result.linked > 0) {
            CRM.alert(ts('%1 payment(s) linked.', {1: result.linked}), ts('SEPA payment relation added'), 'success');
        }
        if (result.unlinked > 0) {
            CRM.alert(ts('%1 payment(s) removed.', {1: result.unlinked}), ts('SEPA payment relation deleted'), 'success');
        }
        if (result.errors && result.errors.length) {
            CRM.alert(result.errors.join('<br/>'), ts('SEPA payment relation'), 'error');
        }
    }

    $('body')
        // one row
        .on('change', '.im-sepa-link', function() {
            run($(this).closest('.im-sepa-section'), this.checked ? 'link' : 'unlink', {key: String($(this).data('key'))});
        })
        // all rows
        .on('change', '.im-sepa-group', function() {
            run($(this).closest('.im-sepa-section'), this.checked ? 'linkall' : 'unlinkall');
        })
        // selected instalments with selected SEPA payments
        .on('click', '.im-sepa-cross', function(e) {
            e.preventDefault();
            var $section = $(this).closest('.im-sepa-section');
            var rates = $section.find('.im-sepa-select-rate:checked').map(function() { return this.value; }).get();
            var sdds = $section.find('.im-sepa-select-sdd:checked').map(function() { return this.value; }).get();

            if (!rates.length || !sdds.length) {
                CRM.alert(ts('Please select on both sides a cross link relation.'), ts('SEPA cross link relation'), 'info');
                return;
            }
            if (rates.length > 1 && sdds.length > 1) {
                CRM.alert(ts('Please select a 1:n or n:1 relation.'), ts('SEPA cross link relation'), 'info');
                return;
            }
            run($section, 'cross', {rates: rates, sdds: sdds});
        });
});
