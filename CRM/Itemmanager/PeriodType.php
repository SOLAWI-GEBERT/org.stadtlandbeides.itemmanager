<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Duration unit of a period (civicrm_itemmanager_periods.period_type): how long one instalment covers.
 *
 * "4 × quarter" means four instalments, one every three months; "1 × year" one instalment for the whole year.
 * The numbers are stored and must not change. 0 to 3 were the positions of the option group
 * "recur_frequency_units", where they are not fixed; there is no quarter in it.
 */
class CRM_Itemmanager_PeriodType {

    const DAY = 0;
    const WEEK = 1;
    const MONTH = 2;
    const YEAR = 3;
    const QUARTER = 4;

    /** name in the settings form, unit and interval of a recurring contribution, unit and count of DateInterval */
    private const TYPES = [
        self::DAY => ['day', 'day', 1, 'D', 1],
        self::WEEK => ['week', 'week', 1, 'D', 7],
        self::MONTH => ['month', 'month', 1, 'M', 1],
        self::QUARTER => ['quarter', 'month', 3, 'M', 3],
        self::YEAR => ['year', 'year', 1, 'Y', 1],
    ];

    private static function get($type): array {
        // month is the default, as for a price field value without Itemmanager settings
        return self::TYPES[$type === NULL ? self::MONTH : (int) $type] ?? self::TYPES[self::MONTH];
    }

    /** Name used in the settings form. */
    public static function getName($type): string {
        return self::get($type)[0];
    }

    /** Type of a name of the settings form, NULL if there is none. */
    public static function fromName($name): ?int {
        foreach (self::TYPES as $type => $definition) {
            if ($definition[0] === (string) $name) {
                return $type;
            }
        }
        return NULL;
    }

    /** @return string[] name => label, from short to long */
    public static function getOptions(): array {
        return [
            'day' => E::ts('Day'),
            'week' => E::ts('Week'),
            'month' => E::ts('Month'),
            'quarter' => E::ts('Quarter'),
            'year' => E::ts('Year'),
        ];
    }

    /** @return array{0: string, 1: int} frequency_unit and frequency_interval of a plan with such instalments */
    public static function getFrequency($type): array {
        return array_slice(self::get($type), 1, 2);
    }

    /** Months one period covers, 0 if it is shorter than a month. */
    public static function getMonths($type): int {
        [, , , $unit, $count] = self::get($type);
        return ['D' => 0, 'M' => $count, 'Y' => 12 * $count][$unit];
    }

    /** Start of the period that begins $periods periods after the given date. */
    public static function add(DateTime $date, int $periods, $type): DateTime {
        [, , , $unit, $count] = self::get($type);
        return (clone $date)->add(new DateInterval('P' . ($periods * $count) . $unit));
    }

    /** Last day of $periods periods beginning with the given date. */
    public static function getLastDay(DateTime $start, int $periods, $type): DateTime {
        return self::add($start, $periods, $type)->sub(new DateInterval('P1D'));
    }

    /** What a setting covers, e.g. "4 × Quarter, 1. April – 31. March". The year of the start has no meaning. */
    public static function describe(int $periods, $type, DateTime $start): string {
        $format = fn(DateTime $date) => trim(CRM_Utils_Date::customFormat($date->format('Y-m-d'), '%e. %B'));
        return E::ts('%1 × %2, %3 – %4', [
            1 => $periods,
            2 => self::getOptions()[self::getName($type)],
            3 => $format($start),
            4 => $format(self::getLastDay($start, max(1, $periods), $type)),
        ]);
    }

}
