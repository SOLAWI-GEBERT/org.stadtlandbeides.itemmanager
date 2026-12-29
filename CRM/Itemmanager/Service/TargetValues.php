<?php

/**
 * What an instalment of an item should look like according to its price set and the settings of its period:
 * price, tax, label and date. The repair pages and the renewal calculate with this class only, so that a
 * renewed or repaired instalment is never reported again.
 */
class CRM_Itemmanager_Service_TargetValues {

    /**
     * Number the price of the price field value is divided by. An item with its own number of instalments
     * (period exception) uses that one; a reverse period and an item without period have the full price
     * in every instalment.
     */
    public static function getDivisor(int $periods, bool $exception, int $exceptionPeriods, bool $reverse): int {
        if ($reverse) {
            return 1;
        }
        return max(1, $exception ? $exceptionPeriods : $periods);
    }

    /**
     * Price per instalment, label and financial type of a price field value.
     *
     * @return array{periods: int, unit_price: float, label: string, financial_type_id: int, period_start_on: ?string}|null
     *   NULL if the price field value does not exist (any more)
     */
    public static function forPriceFieldValue(int $priceFieldValueId): ?array {
        $dao = CRM_Core_DAO::executeQuery("
            SELECT price_field_value.label, price_field_value.amount, price_field_value.financial_type_id,
                   item.enable_period_exception, item.exception_periods,
                   period.periods, period.reverse, period.period_start_on, period.period_type
            FROM civicrm_price_field_value price_field_value
            LEFT JOIN civicrm_itemmanager_settings item ON item.price_field_value_id = price_field_value.id
            LEFT JOIN civicrm_itemmanager_periods period ON period.id = item.itemmanager_periods_id
            WHERE price_field_value.id = %1
            ORDER BY item.id
            LIMIT 1
        ", [1 => [$priceFieldValueId, 'Integer']]);
        if (!$dao->fetch()) {
            return NULL;
        }
        // without period the exception does not count either
        $divisor = $dao->periods === NULL ? 1 : self::getDivisor(
            (int) $dao->periods, (bool) $dao->enable_period_exception, (int) $dao->exception_periods, (bool) $dao->reverse
        );
        return [
            'periods' => $divisor,
            'unit_price' => CRM_Itemmanager_Util::roundMoney($dao->amount / $divisor),
            'label' => $dao->label,
            'financial_type_id' => (int) $dao->financial_type_id,
            // instalments paid by the day or week have no fixed day of the month
            'period_start_on' => $dao->period_type === NULL || CRM_Itemmanager_PeriodType::getMonths($dao->period_type) > 0 ? $dao->period_start_on : NULL,
        ];
    }

    /**
     * Unit price, total and tax of a line. The total is calculated with the rounded unit price,
     * otherwise quantity × unit price would not match the stored total.
     *
     * @return array{unit_price: float, line_total: float, tax_amount: float}
     */
    public static function getAmounts($qty, $unitPrice, $financialTypeId): array {
        $unitPrice = CRM_Itemmanager_Util::roundMoney($unitPrice);
        $rate = CRM_Itemmanager_Util::isTaxEnabledInFinancialType($financialTypeId)
            ? (float) CRM_Itemmanager_Util::getTaxRateInFinancialType($financialTypeId) : 0.0;
        return [
            'unit_price' => $unitPrice,
            'line_total' => CRM_Itemmanager_Util::roundMoney($qty * $unitPrice),
            'tax_amount' => CRM_Itemmanager_Util::roundMoney($qty * $unitPrice * $rate / 100.0),
        ];
    }

    /**
     * Core, Membership Extras and earlier versions round totals and tax differently (15.83 or 15.8333).
     * Such lines are right; reporting them would only move contributions by a cent.
     */
    private static function differsByACent($a, $b): bool {
        return CRM_Itemmanager_Util::roundMoney(abs((float) $a - (float) $b)) >= 0.01;
    }

    /**
     * Date of an instalment: its month with the day the period starts on, in a shorter month the last day.
     *
     * @return string Y-m-d H:i:s
     */
    public static function getDate(string $receiveDate, ?string $periodStart): string {
        $date = (new DateTime($receiveDate))->setTime(0, 0);
        if ($periodStart) {
            $day = min((int) (new DateTime($periodStart))->format('j'), (int) $date->format('t'));
            $date->setDate((int) $date->format('Y'), (int) $date->format('n'), $day);
        }
        return $date->format('Y-m-d H:i:s');
    }

    /**
     * Target values of an existing line. Where nothing is known about it (price field value deleted, or not
     * in the template instalment), label and price stay as they are.
     *
     * @param array $line price_field_value_id, label, qty, unit_price, line_total, tax_amount, financial_type_id
     * @param string $receiveDate date of the instalment
     * @param array|null $template NULL = compare with the price set, otherwise the same item of the template
     *   instalment (label, unit_price), empty if it has none
     * @return array{periods: int, date: string, label: ?string, unit_price: float, line_total: float, tax_amount: float, price_differs: bool}
     */
    public static function forLine(array $line, string $receiveDate, ?array $template = NULL): array {
        $priceSet = self::forPriceFieldValue((int) $line['price_field_value_id']);
        $target = [
            'periods' => $priceSet['periods'] ?? 1,
            'date' => self::getDate($receiveDate, $priceSet['period_start_on'] ?? NULL),
            'label' => $line['label'],
            'unit_price' => (float) $line['unit_price'],
            'line_total' => (float) $line['line_total'],
            'tax_amount' => (float) $line['tax_amount'],
            'price_differs' => FALSE,
        ];

        $source = $template ?? $priceSet;
        if (!$source) {
            return $target;
        }
        $target['label'] = $source['label'];
        // a cancelled line does not take over the price of the template
        if ($template === NULL || $line['qty'] > 0) {
            // tax of the line's own financial type, as core calculates it; the repair does not change the type
            $target = array_merge($target, self::getAmounts($line['qty'], $source['unit_price'], $line['financial_type_id']));
            $target['price_differs'] = !CRM_Itemmanager_Util::moneyEquals($line['unit_price'], $target['unit_price'])
                || self::differsByACent($line['line_total'], $target['line_total'])
                || self::differsByACent($line['tax_amount'], $target['tax_amount']);
        }
        return $target;
    }

}
