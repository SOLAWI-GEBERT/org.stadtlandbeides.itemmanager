<div class="crm-block crm-content-block itemmanager-consistency">

  <div class="help">
    {ts domain="org.stadtlandbeides.itemmanager"}This page only displays. Nothing is changed here. Use the linked tools for repairs.{/ts}
  </div>

  {if $detail_error}
    <div class="messages status no-popup itemmanager-consistency-error">{$detail_error|escape}</div>
  {/if}

  {if $detail}
    <p><a class="button itemmanager-consistency-back" href="{$base_url}"><span><i class="crm-i fa-chevron-left"></i> {ts domain="org.stadtlandbeides.itemmanager"}Back to overview{/ts}</span></a></p>
    <div class="clear"></div>
    <h3 class="itemmanager-consistency-title">{$detail.check.title|escape}</h3>
    <p>{$detail.check.description|escape}</p>
    {if $detail.check.tool}
      <p>{ts domain="org.stadtlandbeides.itemmanager"}Tool for this:{/ts} <a class="itemmanager-consistency-tool" href="{$detail.check.tool.url}">{$detail.check.tool.label|escape}</a></p>
    {/if}
    {if $detail.rows|@count eq 0}
      <div class="messages status no-popup itemmanager-consistency-empty">{ts domain="org.stadtlandbeides.itemmanager"}Nothing found.{/ts}</div>
    {else}
      {if $detail.rows|@count ge $detail.limit}
        <div class="messages status no-popup itemmanager-consistency-limit">{ts domain="org.stadtlandbeides.itemmanager" 1=$detail.limit}Only the first %1 records are shown.{/ts}</div>
      {/if}
      <table class="selector row-highlight itemmanager-consistency-rows">
        <thead>
          <tr>
            {foreach from=$detail.columns key=alias item=label}
              <th>{$label|escape}</th>
            {/foreach}
          </tr>
        </thead>
        <tbody>
          {foreach from=$detail.rows item=row}
            <tr class="{cycle values="odd-row,even-row"}">
              {foreach from=$detail.columns key=alias item=label}
                <td data-column="{$alias}">
                  {if $alias eq 'contact_id'}
                    {if $row.contact_url}<a href="{$row.contact_url}">{$row.contact_name|escape}</a> ({$row.contact_id}){else}–{/if}
                  {else}
                    {$row.$alias|escape}
                  {/if}
                </td>
              {/foreach}
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/if}
  {else}
    <p class="itemmanager-consistency-summary" data-findings="{$findings}" data-total="{$checks_total}">
      {if $findings eq 0}
        {ts domain="org.stadtlandbeides.itemmanager" 1=$checks_total}%1 checks, nothing found.{/ts}
      {else}
        {ts domain="org.stadtlandbeides.itemmanager" 1=$checks_total 2=$findings}%1 checks, %2 of them with findings.{/ts}
      {/if}
      <span class="description itemmanager-consistency-duration">{ts domain="org.stadtlandbeides.itemmanager" 1=$seconds}Calculated just now in %1 seconds.{/ts}</span>
    </p>
    {foreach from=$groups key=groupKey item=group}
      <h3>{$group.label|escape}</h3>
      <table class="selector itemmanager-consistency-group" data-group="{$groupKey}">
        <thead>
          <tr>
            <th style="width:6em">{ts domain="org.stadtlandbeides.itemmanager"}Level{/ts}</th>
            <th>{ts domain="org.stadtlandbeides.itemmanager"}What is checked{/ts}</th>
            <th style="width:7em;text-align:right">{ts domain="org.stadtlandbeides.itemmanager"}Found{/ts}</th>
            <th style="width:16em">{ts domain="org.stadtlandbeides.itemmanager"}Tool{/ts}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$group.checks item=check}
            <tr class="{cycle values="odd-row,even-row"}" data-check="{$check.key}" data-level="{$check.level}" data-number="{$check.number}">
              <td>{if $check.number}{$levels[$check.level]|escape}{/if}</td>
              <td>
                <strong>{$check.title|escape}</strong><br/>
                <span class="description">{$check.description|escape}</span>
                {if $check.error}<br/><span class="crm-error">{$check.error|escape}</span>{/if}
              </td>
              <td style="text-align:right" class="itemmanager-consistency-number">
                {if $check.error}?{elseif $check.number}<a href="{$check.url}"><strong>{$check.number}</strong></a>{else}0{/if}
              </td>
              <td>{if $check.tool}<a href="{$check.tool.url}">{$check.tool.label|escape}</a>{/if}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/foreach}
  {/if}
</div>
