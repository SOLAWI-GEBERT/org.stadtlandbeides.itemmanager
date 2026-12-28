{* HEADER *}

<div class="messages status no-popup">
  <div class="icon inform-icon"></div>
  {$message}
  {if $endsMembership}
    <p><strong>{ts domain='org.stadtlandbeides.itemmanager'}This is the last active item of the membership. The membership will be cancelled as well.{/ts}</strong></p>
  {/if}
</div>

{* FOOTER *}
<div class="crm-submit-buttons">
{include file="CRM/common/formButtons.tpl" location="bottom"}
</div>
