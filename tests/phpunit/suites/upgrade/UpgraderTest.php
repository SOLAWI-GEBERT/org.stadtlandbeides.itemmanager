<?php

use CRM_Itemmanager_ExtensionUtil as E;

/**
 * Upgrade steps that move data (the steps that only run an SQL file change
 * the schema and cannot run inside a test transaction).
 *
 * @group headless
 */
class UpgraderTest extends CRM_Itemmanager_Test_SeededTestCase {

  /** @var string[] */
  public $log = [];

  protected function upgrader(): CRM_Itemmanager_Upgrader {
    $upgrader = new CRM_Itemmanager_Upgrader();
    $test = $this;
    $ctx = new \stdClass();
    $ctx->log = new class($test) {

      private $test;

      public function __construct($test) {
        $this->test = $test;
      }

      public function info($message) {
        $this->test->log[] = $message;
      }

    };
    $property = new \ReflectionProperty($upgrader, 'ctx');
    $property->setAccessible(TRUE);
    $property->setValue($upgrader, $ctx);
    return $upgrader;
  }

  protected function managed(string $module, string $name): int {
    return (int) CRM_Core_DAO::singleValueQuery(
      'SELECT COUNT(*) FROM civicrm_managed WHERE module = %1 AND name = %2',
      [1 => [$module, 'String'], 2 => [$name, 'String']]);
  }

  public function testManagedRecordsOfLineitemeditAreTakenOver(): void {
    $insert = "INSERT INTO civicrm_managed (module, name, entity_type, entity_id) VALUES ('biz.jmaconsulting.lineitemedit', %1, %2, %3)";
    CRM_Core_DAO::executeQuery($insert, [1 => ['ut_additional_field', 'String'], 2 => ['PriceField', 'String'], 3 => [987001, 'Integer']]);
    CRM_Core_DAO::executeQuery("DELETE FROM civicrm_managed WHERE name = 'Line_Items'");
    CRM_Core_DAO::executeQuery($insert, [1 => ['Line_Items', 'String'], 2 => ['SavedSearch', 'String'], 3 => [987002, 'Integer']]);

    $this->assertTrue($this->upgrader()->migrateLineitemeditManagedEntities());

    $this->assertSame(1, $this->managed(E::LONG_NAME, 'ut_additional_field'), 'now managed by the Itemmanager');
    $this->assertSame(0, (int) CRM_Core_DAO::singleValueQuery(
      "SELECT COUNT(*) FROM civicrm_managed WHERE module = 'biz.jmaconsulting.lineitemedit'"));
    $this->assertSame(0, $this->managed(E::LONG_NAME, 'Line_Items'), 'the search is recreated by the managed system');
    $this->assertSame(0, (int) CRM_Core_DAO::singleValueQuery("SELECT COUNT(*) FROM civicrm_saved_search WHERE name = 'Line_Items'"));
    $this->assertNotEmpty($this->log);
  }

  public function testNetAmountIsFilledWhereItIsMissing(): void {
    $contact = (int) \Civi\Api4\Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')->addValue('last_name', 'Netto')->execute()->first()['id'];
    $insert = function (float $total, ?float $fee, ?float $net) use ($contact): int {
      CRM_Core_DAO::executeQuery(
        'INSERT INTO civicrm_contribution (contact_id, total_amount, fee_amount, net_amount, is_test) VALUES (%1, %2, '
        . ($fee === NULL ? 'NULL' : $fee) . ', ' . ($net === NULL ? 'NULL' : $net) . ', 1)',
        [1 => [$contact, 'Integer'], 2 => [$total, 'Float']]);
      return (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
    };
    $missing = $insert(100.0, 5.0, 0.0);
    $null = $insert(100.0, 2.5, NULL);
    $set = $insert(100.0, 5.0, 90.0);
    $noFee = $insert(100.0, 0.0, 0.0);

    $this->assertTrue($this->upgrader()->updateContributionNetAmount());

    $net = function (int $id) {
      return CRM_Core_DAO::singleValueQuery("SELECT net_amount FROM civicrm_contribution WHERE id = $id");
    };
    $this->assertEquals(95.0, (float) $net($missing));
    $this->assertEquals(97.5, (float) $net($null));
    $this->assertEquals(90.0, (float) $net($set), 'an existing net amount stays');
    $this->assertEquals(0.0, (float) $net($noFee), 'without fee nothing is computed');
  }

  public function testAdditionalPriceFieldsAreGeneratedOnlyOnce(): void {
    $count = function (): int {
      return (int) CRM_Core_DAO::singleValueQuery(
        "SELECT COUNT(*) FROM civicrm_price_field pf
          JOIN civicrm_price_set ps ON ps.id = pf.price_set_id AND ps.name = 'default_contribution_amount'
          WHERE pf.label LIKE 'Additional Line Item%'");
    };
    $this->assertTrue($this->upgrader()->generateLineItemPriceFields());
    $first = $count();
    $this->assertGreaterThan(0, $first);
    $this->assertTrue($this->upgrader()->generateLineItemPriceFields());
    $this->assertSame($first, $count(), 'a second run adds nothing');
  }

  public function testPriceFieldGenerationIsSkippedWithoutDefaultPriceSet(): void {
    CRM_Core_DAO::executeQuery("UPDATE civicrm_price_set SET name = 'ut_renamed' WHERE name = 'default_contribution_amount'");
    $this->assertTrue($this->upgrader()->generateLineItemPriceFields());
    $this->assertStringContainsString('skipping', implode(' ', $this->log));
  }

}
