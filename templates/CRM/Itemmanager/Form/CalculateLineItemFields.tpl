{literal}
  <script type="text/javascript">
    CRM.$(function($) {
      function changeTaxAmount(line_total, financial_type_id) {
        if ($('#tax_amount').length) {
          var tax_rates = {/literal}{$taxRates}{literal};
          var tax_amount = 0;
          if (financial_type_id in tax_rates) {
            tax_amount = (tax_rates[financial_type_id] / 100 ) * line_total;
            $('#tax_amount', $form).val(formatMoney4(tax_amount));
          }
          else {
            $('#tax_amount', $form).val('');
          }
        }
      }

      // 4 decimals like civicrm_line_item (DECIMAL 20,4); CRM.formatMoney would round to 2 (H25)
      function formatMoney4(val) {
        return (Math.round(val * 10000) / 10000).toFixed(4).replace('.', separator);
      }

      function parseLocaleNumber(val) {
        if (!val) return 0;
        return parseFloat(val.replace(thousandMarker, '').replace(separator, '.')) || 0;
      }

      var $form = $('form.{/literal}{$form.formClass}{literal}');
      var thousandMarker = "{/literal}{$config->monetaryThousandSeparator}{literal}";
      var separator = "{/literal}{$config->monetaryDecimalPoint}{literal}";
      $('#qty, #unit_price, #financial_type_id', $form).change( function() {
        var unit_price = parseLocaleNumber($('#unit_price', $form).val());
        var qty = parseInt($('#qty', $form).val(), 10) || 0;
        var totalAmount = formatMoney4(qty * unit_price);
        $('#line_total', $form).val(totalAmount);
        changeTaxAmount((qty * unit_price), $('#financial_type_id').val());
      });
    });

  </script>
{/literal}
