{* SEPA payment assignment for all members: filters, figures per contact, link/unlink the selected contacts. *}
<div class="crm-block crm-content-block im-sepa-all"
     data-stub-url="{$stub_url}" data-section-url="{$section_url}" data-contact-url="{$contact_url}">

    <div class="help">
        {ts domain="org.stadtlandbeides.itemmanager"}Shows for every member which SEPA payments can be linked to the instalments of the payment plan. Choose the financial type and the months, run the analysis, select contacts and link them. Rows marked "Review" have amounts that do not match; open the details to decide.{/ts}
    </div>

    <div class="itemmanager-toolbar">
        <div class="filter-group">
            <label>
                {ts domain="org.stadtlandbeides.itemmanager"}Financial type{/ts}
                <select id="im-sepa-all-fid">
                    {foreach from=$financial_types key=fid item=fname}
                        <option value="{$fid}">{$fname}</option>
                    {/foreach}
                </select>
            </label>
            <div class="separator"></div>
            <label>
                {ts domain="org.stadtlandbeides.itemmanager"}Months from{/ts}
                <input type="month" id="im-sepa-all-from" value="{$month_from}" />
            </label>
            <label>
                {ts domain="org.stadtlandbeides.itemmanager"}to{/ts}
                <input type="month" id="im-sepa-all-to" value="{$month_to}" />
            </label>
            <div class="separator"></div>
            <div class="itemmanager-tag-dropdown">
                <button type="button" id="im-sepa-all-tags-toggle" class="crm-button">
                    <i class="crm-i fa-ban"></i>
                    {ts domain="org.stadtlandbeides.itemmanager"}Exclude Tags{/ts}
                    <span id="im-sepa-all-tags-count"></span>
                    <i class="crm-i fa-caret-down"></i>
                </button>
                <div id="im-sepa-all-tags-panel" class="tag-dropdown-panel" style="display:none;">
                    {foreach from=$tags item=tag}
                        <label class="tag-dropdown-item">
                            <input type="checkbox" class="im-sepa-all-tagfilter" value="{$tag.id}" />
                            {$tag.label}
                        </label>
                    {/foreach}
                    {if !$tags}
                        <div class="tag-dropdown-empty">{ts domain="org.stadtlandbeides.itemmanager"}No tags available{/ts}</div>
                    {/if}
                </div>
            </div>
        </div>
        <div class="action-group">
            <button type="button" id="im-sepa-all-start" class="crm-button" {if !$financial_types}disabled{/if}>
                <i class="crm-i fa-search"></i> {ts domain="org.stadtlandbeides.itemmanager"}Start analysis{/ts}
            </button>
        </div>
    </div>

    {if !$financial_types}
        <div class="messages status no-popup">{ts domain="org.stadtlandbeides.itemmanager"}No financial types are managed by the Itemmanager yet.{/ts}</div>
    {/if}

    <div id="im-sepa-all-progress" style="display:none;">
        <div class="itemmanager-progress-container"><div id="im-sepa-all-bar"></div></div>
        <div id="im-sepa-all-progress-label"></div>
    </div>

    <div id="im-sepa-all-results" style="display:none;">

        {* state chips: figures and filter in one *}
        <div class="im-sepa-all-chips">
            <button type="button" class="im-sepa-all-chip active" data-state="all">
                {ts domain="org.stadtlandbeides.itemmanager"}All{/ts} <span class="count" data-count="all">0</span>
            </button>
            <button type="button" class="im-sepa-all-chip state-linkable" data-state="linkable"
                    title="{ts domain="org.stadtlandbeides.itemmanager"}SEPA payments match the open instalments exactly{/ts}">
                {ts domain="org.stadtlandbeides.itemmanager"}Linkable{/ts} <span class="count" data-count="linkable">0</span>
            </button>
            <button type="button" class="im-sepa-all-chip state-review" data-state="review"
                    title="{ts domain="org.stadtlandbeides.itemmanager"}Amounts differ, or SEPA payments without an instalment{/ts}">
                {ts domain="org.stadtlandbeides.itemmanager"}Review{/ts} <span class="count" data-count="review">0</span>
            </button>
            <button type="button" class="im-sepa-all-chip state-open" data-state="open"
                    title="{ts domain="org.stadtlandbeides.itemmanager"}Open instalments without a SEPA payment{/ts}">
                {ts domain="org.stadtlandbeides.itemmanager"}Open without SEPA{/ts} <span class="count" data-count="open">0</span>
            </button>
            <button type="button" class="im-sepa-all-chip state-done" data-state="done"
                    title="{ts domain="org.stadtlandbeides.itemmanager"}Everything is linked or paid{/ts}">
                {ts domain="org.stadtlandbeides.itemmanager"}Done{/ts} <span class="count" data-count="done">0</span>
            </button>
            <input type="search" id="im-sepa-all-search" placeholder="{ts domain="org.stadtlandbeides.itemmanager"}Search name{/ts}" />
        </div>

        <table class="report-layout im-sepa-all-totals">
            <tr>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Linkable (exact){/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Linkable (amount differs){/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Open without SEPA{/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}SEPA without instalment{/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Linked{/ts}</th>
            </tr>
            <tr>
                <td data-total="exact"></td>
                <td data-total="differ"></td>
                <td data-total="open"></td>
                <td data-total="free"></td>
                <td data-total="linked"></td>
            </tr>
        </table>

        <div class="itemmanager-toolbar">
            <div class="filter-group">
                <label title="{ts domain="org.stadtlandbeides.itemmanager"}Link only months whose SEPA payments give exactly the open amount{/ts}">
                    <input type="checkbox" id="im-sepa-all-exact" checked />
                    {ts domain="org.stadtlandbeides.itemmanager"}Only matching amounts{/ts}
                </label>
            </div>
            <button type="button" id="im-sepa-all-link" class="crm-button" disabled>
                <i class="crm-i fa-link"></i> {ts domain="org.stadtlandbeides.itemmanager"}Link selected{/ts}
                (<span class="im-sepa-all-selected">0</span>)
            </button>
            <button type="button" id="im-sepa-all-unlink" class="crm-button" disabled>
                <i class="crm-i fa-chain-broken"></i> {ts domain="org.stadtlandbeides.itemmanager"}Unlink selected{/ts}
                (<span class="im-sepa-all-selected">0</span>)
            </button>
        </div>

        <table class="selector row-highlight im-sepa-all-table">
            <thead>
            <tr>
                <th><input type="checkbox" id="im-sepa-all-select-all" title="{ts domain="org.stadtlandbeides.itemmanager"}Select all shown contacts{/ts}" /></th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Contact{/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Tags{/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}State{/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Linkable (exact){/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Amount differs{/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Open without SEPA{/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}SEPA without instalment{/ts}</th>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Linked{/ts}</th>
                <th></th>
            </tr>
            </thead>
            <tbody id="im-sepa-all-body"></tbody>
        </table>
        <div id="im-sepa-all-empty" class="messages status no-popup" style="display:none;">
            {ts domain="org.stadtlandbeides.itemmanager"}No contacts for this filter.{/ts}
        </div>
    </div>
</div>

{crmStyle ext="org.stadtlandbeides.itemmanager" file="css/sepaLink.css"}
{crmStyle ext="org.stadtlandbeides.itemmanager" file="css/sepaLinkAll.css"}
{crmScript ext="org.stadtlandbeides.itemmanager" file="js/sepaLink.js"}
{crmScript ext="org.stadtlandbeides.itemmanager" file="js/sepaLinkAll.js"}
