/** "Item Maintenance" for all members and "Update Items" for a single contact; the common part is js/itemScan.js */
CRM.$(function($) {
    var ts = CRM.ts('org.stadtlandbeides.itemmanager');
    // Set when the page runs for a single contact ("Update Items" on the contact's dashboard)
    var contactId = parseInt($('#itemmanager-contact-id').val(), 10) || 0;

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

    CRM.itemmanagerScan({
        prefix: 'itemmanager',
        texts: {
            starting: ts('Starting analysis...'),
            scanned: function(response) {
                return contactId ? ts('Analyzing...') : ts('Analyzed %1 of %2 contacts...', {1: response.processed, 2: response.total});
            },
            complete: ts('Analysis complete.'),
            nothingFound: ts('No items found that need updating. Try different filter options.')
        },
        getFilters: function() {
            return {
                filter_sync: $('#filter_sync').is(':checked') ? 1 : 0,
                filter_harmonize: $('#filter_harmonize').is(':checked') ? 1 : 0,
                filter_orphan: $('#filter_orphan').is(':checked') ? 1 : 0,
                date_from: $('#date_from').val(),
                exclude_tag_ids: $('.filter-tag-cb:checked').map(function() { return $(this).val(); }).get().join(','),
                cid: contactId || undefined
            };
        },
        // creating an instalment takes longer and counts more
        blockSize: 50,
        lists: [{name: 'createlist', json: true, weight: 5}, {name: 'deletelist'}, {name: 'viewlist'}],
        statsFirst: contactId ? [] : [{
            label: ts('Affected contacts'),
            count: function(items) {
                return new Set(items.map(function(item) { return item.contact_id; })).size;
            }
        }],
        // Contact and tags (not shown for a single contact)
        extraColumns: contactId ? 0 : 2,
        getExtraCells: function(item, isLineItem) {
            if (contactId) return '';
            var $name = $('<td>').text(item.display_name || '');
            if (isLineItem) {
                $name.wrapInner($('<a target="_blank">').attr('href', CRM.url('civicrm/contact/view', {reset: 1, cid: item.contact_id})));
            }
            var $tags = $('<td>').append((item.tags || []).map(function(tag) {
                return $('<span class="itemmanager-tag">').text(tag.label || '');
            }));
            return $name[0].outerHTML + $tags[0].outerHTML;
        },
        // Single contact: show what is left right away (a full run over all contacts is too slow for that)
        onFinished: function(sum, helpers) {
            if (contactId && helpers.isOpen()) {
                helpers.restart();
            }
        }
    });
});
