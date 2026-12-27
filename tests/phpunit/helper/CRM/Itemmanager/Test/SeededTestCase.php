<?php

use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Base class for tests with seeded data.
 */
abstract class CRM_Itemmanager_Test_SeededTestCase extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  /** @var array */
  protected $seedIds = [];

  /**
   * Extensions the Itemmanager requires (info.xml). They are installed before
   * it, once per test database - never inside a test.
   */
  const REQUIRED_EXTENSIONS = ['org.project60.sepa', 'uk.co.compucorp.membershipextras'];

  /**
   * Builds the test database once: required extensions, then this extension.
   * Civi\Test only rebuilds when this definition changes.
   */
  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->install(self::REQUIRED_EXTENSIONS)
      ->installMe(dirname(__DIR__, 6))
      ->apply();
  }

  /**
   * Every test runs in a transaction (TransactionalInterface) that is rolled
   * back afterwards. So each test seeds what it needs and nothing has to be
   * cleaned up. Tests must not change the schema (DDL ends the transaction).
   */
  public function setUp(): void {
    parent::setUp();
    // The tests act as an administrator: without a user the production code
    // that checks permissions (API4 with checkPermissions) finds no records.
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['all CiviCRM permissions and ACLs'];
    $this->seedIds = [];
    $this->seedDatabase();
  }

  /**
   * Seed minimal data for tests.
   */
  protected function seedDatabase(): void {
    // Seed: create an organization.
    $org = \Civi\Api4\Contact::create(FALSE)
      ->addValue('contact_type', 'Organization')
      ->addValue('organization_name', 'Unit Test Org')
      ->execute()
      ->first();

    if (!empty($org['id'])) {
      $this->seedIds['organization'][] = $org['id'];
    }

    // Seed: create financial type (Membership VAT 19).
    $finType = \Civi\Api4\FinancialType::create(FALSE)
      ->addValue('name', 'Membership VAT 19')
      ->addValue('is_taxable', TRUE)
      ->addValue('is_active', TRUE)
      ->execute()
      ->first();

    if (!empty($finType['id'])) {
      $this->seedIds['financial_type'][] = $finType['id'];
    }

    // Seed: create membership type.
    $memType = \Civi\Api4\MembershipType::create(FALSE)
      ->addValue('name', 'Unit Test Membership')
      ->addValue('member_of_contact_id', $org['id'] ?? NULL)
      ->addValue('financial_type_id', $finType['id'] ?? NULL)
      ->addValue('duration_unit', 'year')
      ->addValue('duration_interval', 1)
      ->addValue('period_type', 'fixed')
      // MMDD: the period starts on 1 January and rolls over on 31 December.
      ->addValue('fixed_period_start_day', 101)
      ->addValue('fixed_period_rollover_day', 1231)
      ->addValue('minimum_fee', 100)
      ->addValue('is_active', TRUE)
      ->execute()
      ->first();

    if (!empty($memType['id'])) {
      $this->seedIds['membership_type'][] = $memType['id'];
    }

    // Seed: create financial account (type id = 7).
    $finAcc = \Civi\Api4\FinancialAccount::create(FALSE)
      ->addValue('name', 'Unit Test VAT Account')
      ->addValue('financial_account_type_id', 7)
      ->addValue('is_active', TRUE)
      ->execute()
      ->first();

    if (!empty($finAcc['id'])) {
      $this->seedIds['financial_account'][] = $finAcc['id'];
    }

    // Seed: link via EntityFinancialAccount (account_relationship = Tax).
    $accountRelValue = $this->findAccountRelationshipValue('Tax');

    $efa = \Civi\Api4\EntityFinancialAccount::create(FALSE)
      ->addValue('entity_table', 'civicrm_financial_type')
      ->addValue('entity_id', $finType['id'] ?? NULL)
      ->addValue('financial_account_id', $finAcc['id'] ?? NULL)
      ->addValue('account_relationship', $accountRelValue)
      ->execute()
      ->first();

    if (!empty($efa['id'])) {
      $this->seedIds['entity_financial_account'][] = $efa['id'];
    }

    // Seed: price set.
    $priceSet = \Civi\Api4\PriceSet::create(FALSE)
      ->addValue('name', 'unit_test_priceset')
      ->addValue('title', 'Unit Test PriceSet')
      ->addValue('extends', 'Membership')
      ->addValue('is_active', TRUE)
      ->addValue('financial_type_id', $finType['id'] ?? NULL)
      ->execute()
      ->first();

    if (!empty($priceSet['id'])) {
      $this->seedIds['price_set'][] = $priceSet['id'];
    }

    // Seed: price field for membership type (checkbox).
    $pfMembership = \Civi\Api4\PriceField::create(FALSE)
      ->addValue('price_set_id', $priceSet['id'] ?? NULL)
      ->addValue('name', 'membership_type')
      ->addValue('label', 'Membership Type')
      ->addValue('html_type', 'CheckBox')
      ->addValue('is_active', TRUE)
      ->execute()
      ->first();

    if (!empty($pfMembership['id'])) {
      $this->seedIds['price_field'][] = $pfMembership['id'];
    }

    $pfvMembership = \Civi\Api4\PriceFieldValue::create(FALSE)
      ->addValue('price_field_id', $pfMembership['id'] ?? NULL)
      ->addValue('label', 'Unit Test Membership')
      ->addValue('amount', 100)
      ->addValue('membership_type_id', $memType['id'] ?? NULL)
      ->addValue('financial_type_id', $finType['id'] ?? NULL)
      ->addValue('is_active', TRUE)
      ->execute()
      ->first();

    if (!empty($pfvMembership['id'])) {
      $this->seedIds['price_field_value'][] = $pfvMembership['id'];
    }

    // Seed: optional fee with tax (checkbox).
    $pfOptional = \Civi\Api4\PriceField::create(FALSE)
      ->addValue('price_set_id', $priceSet['id'] ?? NULL)
      ->addValue('name', 'optional_fee')
      ->addValue('label', 'Optional Fee (Taxable)')
      ->addValue('html_type', 'CheckBox')
      ->addValue('is_active', TRUE)
      ->execute()
      ->first();

    if (!empty($pfOptional['id'])) {
      $this->seedIds['price_field'][] = $pfOptional['id'];
    }

    $pfvOptional = \Civi\Api4\PriceFieldValue::create(FALSE)
      ->addValue('price_field_id', $pfOptional['id'] ?? NULL)
      ->addValue('label', 'Optional Fee')
      ->addValue('amount', 10)
      ->addValue('financial_type_id', $finType['id'] ?? NULL)
      ->addValue('is_active', TRUE)
      ->execute()
      ->first();

    if (!empty($pfvOptional['id'])) {
      $this->seedIds['price_field_value'][] = $pfvOptional['id'];
    }
  }

  /**
   * Find option value for account_relationship (e.g. Tax).
   */
  protected function findAccountRelationshipValue(string $labelOrName): int {
    $dao = CRM_Core_DAO::executeQuery(
      "SELECT ov.value FROM civicrm_option_value ov
       JOIN civicrm_option_group og ON og.id = ov.option_group_id
       WHERE og.name = 'account_relationship'
         AND (ov.name = %1 OR ov.label = %1)
       LIMIT 1",
      [1 => [$labelOrName, 'String']]
    );
    if ($dao->fetch()) {
      return (int) $dao->value;
    }

    // Fallback: any value that contains the label.
    $dao = CRM_Core_DAO::executeQuery(
      "SELECT ov.value FROM civicrm_option_value ov
       JOIN civicrm_option_group og ON og.id = ov.option_group_id
       WHERE og.name = 'account_relationship'
         AND (ov.name LIKE %1 OR ov.label LIKE %1)
       LIMIT 1",
      [1 => ['%' . $labelOrName . '%', 'String']]
    );
    if ($dao->fetch()) {
      return (int) $dao->value;
    }

    throw new \RuntimeException("account_relationship option not found: {$labelOrName}");
  }

  /** Financial type with 19 % sales tax. */
  protected function taxedFinancialType(): int {
    Civi::settings()->set('invoicing', TRUE);
    $account = \Civi\Api4\FinancialAccount::create(FALSE)->setValues(['name' => 'Unit Tax ' . uniqid(), 'financial_account_type_id:name' => 'Liability',
      'is_tax' => TRUE, 'tax_rate' => 19, 'is_active' => TRUE, 'contact_id' => 1])->execute()->first()['id'];
    $type = \Civi\Api4\FinancialType::create(FALSE)->setValues(['name' => 'Unit Taxed ' . uniqid(), 'is_active' => TRUE])->execute()->first()['id'];
    \Civi\Api4\EntityFinancialAccount::create(FALSE)->setValues(['entity_table' => 'civicrm_financial_type', 'entity_id' => $type,
      'account_relationship:name' => 'Sales Tax Account is', 'financial_account_id' => $account])->execute();
    Civi::cache('metadata')->clear();
    CRM_Core_PseudoConstant::flush();
    unset(Civi::$statics['CRM_Core_PseudoConstant']);
    return (int) $type;
  }

}
