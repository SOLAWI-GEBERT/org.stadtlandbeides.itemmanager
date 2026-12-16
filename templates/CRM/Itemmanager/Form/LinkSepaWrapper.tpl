{* SEPA payment assignment: one section per financial type, loaded when opened. *}
<h3>{ts domain="org.stadtlandbeides.itemmanager"}SEPA Payment Assignments{/ts}</h3>

<div class="help">
    {ts domain="org.stadtlandbeides.itemmanager"}
        Link here the SEPA payments to the payment plan contributions.
        You can also set the payment contributions manually to paid here.
    {/ts}
</div>

<div id="im-sepa-dialog">
    <div class="crm-block crm-form-block" style="margin: auto">
        <label class="crm-form-checkbox">
            <input type="checkbox" id="SEPAFilterOpen" {if $filter_open}checked{/if}>
            {ts domain="org.stadtlandbeides.itemmanager"}Filter open payments{/ts}
        </label>
        <label class="crm-form-checkbox">
            <input type="checkbox" id="SEPAFilterPast" {if $filter_past}checked{/if}>
            {ts domain="org.stadtlandbeides.itemmanager"}Filter past contributions{/ts}
        </label>
    </div>

    {foreach from=$financial_types key=financial_id item=financial_name}
        <div class="crm-accordion-wrapper collapsed im-sepa-accordion" style="padding: 5px;">
            <div class="crm-accordion-header"
                 data-url="{crmURL p='civicrm/sepastub' q="action=browse&cid=`$contact_id`&fid=`$financial_id`" h=0}">
                {ts domain="org.stadtlandbeides.itemmanager"}Contribution Type{/ts} {$financial_name}
            </div>
            <div class="crm-accordion-body">
                <div class="im-sepa-target">{ts domain="org.stadtlandbeides.itemmanager"}Please wait...{/ts}</div>
            </div>
        </div>
    {/foreach}
</div>

<div class="crm-submit-buttons">
{include file="CRM/common/formButtons.tpl" location="bottom"}
</div>
{crmStyle ext="org.stadtlandbeides.itemmanager" file="css/sepaLink.css"}
{crmScript ext="org.stadtlandbeides.itemmanager" file="js/sepaLink.js"}
