<?php

use CRM_Itemmanager_PeriodType as PeriodType;

/**
 * @group headless
 */
class CRM_Itemmanager_PeriodTypeTest extends CRM_Itemmanager_Test_SeededTestCase {

  public static function periods(): array {
    return [
      'days' => [PeriodType::DAY, '2027-04-11', '2027-04-30', ['day', 1]],
      'weeks are seven days each' => [PeriodType::WEEK, '2027-06-10', '2027-10-20', ['week', 1]],
      'months' => [PeriodType::MONTH, '2028-02-01', '2029-08-31', ['month', 1]],
      'quarters' => [PeriodType::QUARTER, '2029-10-01', '2034-06-30', ['month', 3]],
      'years' => [PeriodType::YEAR, '2037-04-01', '2056-03-31', ['year', 1]],
    ];
  }

  /**
   * @dataProvider periods
   */
  public function testDates(int $type, string $eleventh, string $lastOf29, array $frequency): void {
    $start = new DateTime('2027-04-01');
    $this->assertSame($eleventh, PeriodType::add($start, 10, $type)->format('Y-m-d'));
    $this->assertSame($type === PeriodType::DAY ? '2027-04-29' : $lastOf29,
      PeriodType::getLastDay($start, 29, $type)->format('Y-m-d'));
    $this->assertSame('2027-04-01', $start->format('Y-m-d'), 'the given date stays');
    $this->assertSame($frequency, PeriodType::getFrequency($type));
    $this->assertSame($type, PeriodType::fromName(PeriodType::getName($type)));
    $this->assertArrayHasKey(PeriodType::getName($type), PeriodType::getOptions());
  }

  public function testDescribeShowsTheTimeCovered(): void {
    $start = new DateTime('2000-04-01');
    $this->assertStringContainsString(', 1. April – 30. April', PeriodType::describe(1, PeriodType::MONTH, $start));
    $this->assertStringContainsString('30. June', PeriodType::describe(1, PeriodType::QUARTER, $start));
    $this->assertStringContainsString('31. March', PeriodType::describe(4, PeriodType::QUARTER, $start));
    $this->assertStringContainsString('31. March', PeriodType::describe(1, PeriodType::YEAR, $start));
  }

  public function testReferenceDateOfWeekAndQuarter(): void {
    $this->assertSame('2026-Q4', CRM_Itemmanager_Util::getReferenceDate(new DateTime('2026-12-31'), PeriodType::QUARTER));
    // 31 December and 1 January of the same week
    $this->assertSame('2026-W53', CRM_Itemmanager_Util::getReferenceDate(new DateTime('2026-12-31'), PeriodType::WEEK));
    $this->assertSame('2026-W53', CRM_Itemmanager_Util::getReferenceDate(new DateTime('2027-01-01'), PeriodType::WEEK));
  }

}
