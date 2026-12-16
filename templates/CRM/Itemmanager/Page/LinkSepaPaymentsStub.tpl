{* One section of the SEPA payment assignment: instalments on the left, SEPA contributions on the right. *}
<div class="im-sepa-section" id="SEPALINKSTUB{$financial_id}" data-financial="{$financial_id}" data-contact="{$contact_id}">

    <div class="crm-block crm-form-block" style="margin: auto">
        <a class="button im-sepa-cross" href="#"
           title="{ts domain="org.stadtlandbeides.itemmanager"}Link the selected instalments with the selected SEPA payments{/ts}">
            <span><i class="crm-i fa-random" style="padding-right:5px;"></i>{ts domain="org.stadtlandbeides.itemmanager"}Cross Link{/ts}</span>
        </a>
        <span class="im-sepa-busy" style="display: none;">
            <img src="{$config->resourceBase}i/loading-overlay.gif" alt="busy" width="24"/>
        </span>
    </div>

    {if $rows}
        <table id="SEPASTUBTABLE{$financial_id}" class="im-sepa-table">
            <thead>
            <tr>
                <th>{ts domain="org.stadtlandbeides.itemmanager"}Contribution{/ts} {ts domain="org.stadtlandbeides.itemmanager"}Item{/ts}</th>
                <th>
                    {if $group_possible}
                    <label title="{ts domain="org.stadtlandbeides.itemmanager"}Link or unlink all rows{/ts}">
                        <input type="checkbox" class="cm-toggle im-sepa-group" {if $group_linked}checked{/if}>
                    </label>
                    {/if}
                </th>
                <th>SEPA {ts domain="org.stadtlandbeides.itemmanager"}Payments{/ts}</th>
            </tr>
            </thead>

            <tbody>
            {foreach from=$rows item=row}
                <tr class="{cycle values="odd-row,even-row"}" data-key="{$row.key}">
                    {* left: instalments of the period *}
                    <td class="contrib_table">
                        {foreach from=$row.rates item=rate}
                            <div class="contrib_table-row im-sepa-rate" data-rate="{$rate.id}" data-amount="{$rate.amount}" data-open="{$rate.open}">
                                <div class="contrib_table-cell col-md-fix-tiny crm-i {$rate.statusclass}" title="{$rate.status}"></div>
                                <div class="contrib_table-cell col-md-fix-big">{$rate.label}</div>
                                <div class="contrib_table-cell col-md-fix-tiny"><span class="crm-i fa-bars"></span> {$rate.line_count}</div>
                                <div class="contrib_table-cell col-md-fix-tiny">
                                    <a class="nowrap bold crm-expand-row"
                                       title="{ts domain="org.stadtlandbeides.itemmanager"}view payments{/ts}"
                                       href="{crmURL p='civicrm/payment' q="view=transaction&component=contribution&action=browse&cid=`$contact_id`&id=`$rate.id`&selector=1"}">
                                    </a>
                                </div>
                                <div class="contrib_table-cell col-md-fix-small">&sum; {$rate.amount_display}</div>
                                <div class="contrib_table-cell col-md-auto">
                                    <span class="crm-i fa-calendar-o"></span> {$rate.date_display}</div>
                                <div class="contrib_table-cell col-md-fix-small">
                                    {if $rate.open > 0}
                                        <label><input type="checkbox" class="im-sepa-select-rate" value="{$rate.id}"></label>
                                    {/if}
                                </div>
                            </div>
                        {/foreach}

                        {if $row.rates|@count > 1}
                            <div class="contrib_table-row">
                                <div class="contrib_table-cell col-md-fix-tiny"></div>
                                <div class="contrib_table-cell col-md-fix-big"></div>
                                <div class="contrib_table-cell col-md-fix-tiny"></div>
                                <div class="contrib_table-cell col-md-fix-tiny"></div>
                                <div class="contrib_table-cell col-md-fix-small" style="border-top: 1px solid #000;">
                                    &sum; {$row.total_display}</div>
                                <div class="contrib_table-cell col-md-auto"></div>
                                <div class="contrib_table-cell col-md-fix-small"></div>
                            </div>
                        {/if}
                    </td>

                    {* middle: link switch of the row *}
                    <td>
                        {if $row.linked or $row.linkable}
                            <label><input type="checkbox" class="cm-toggle im-sepa-link" data-key="{$row.key}"
                                          {if $row.linked}checked{/if}></label>
                        {/if}
                    </td>

                    {* right: SEPA contributions linked to the instalments or collected in the same period *}
                    <td class="contrib_table">
                        {foreach from=$row.sdds item=sdd}
                            <div class="contrib_table-row im-sepa-sdd" data-sdd="{$sdd.id}" data-remaining="{$sdd.remaining}"
                                 data-linked="{if $sdd.is_linked}1{else}0{/if}">
                                <div class="contrib_table-cell col-md-auto">
                                    {if $sdd.linkable and $sdd.remaining > 0}
                                        <label><input type="checkbox" class="im-sepa-select-sdd" value="{$sdd.id}"></label>
                                    {/if}
                                </div>
                                <div class="contrib_table-cell col-md-fix-small"><span
                                            class="crm-i fa-calendar-o"></span> {$sdd.date_display}</div>
                                <div class="contrib_table-cell col-md-fix-small">&sum; {$sdd.total_display}
                                    {if $sdd.allocated > 0 and $sdd.remaining > 0}
                                        <br/><small>{ts domain="org.stadtlandbeides.itemmanager" 1=$sdd.remaining_display}%1 left{/ts}</small>
                                    {/if}
                                </div>
                                <div class="contrib_table-cell col-md-fix-big">{$sdd.source}</div>
                                <div class="contrib_table-cell col-md-fix-big">{$sdd.mandate}</div>
                                <div class="contrib_table-cell col-md-fix-tiny crm-i {$sdd.statusclass}" title="{$sdd.status}"></div>
                            </div>
                        {/foreach}
                    </td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    {else}
        <div class="help">{ts domain="org.stadtlandbeides.itemmanager"}Nothing to show. Change the filters to see paid or future instalments.{/ts}</div>
    {/if}
</div>

{crmScript file='js/crm.expandRow.js'}
