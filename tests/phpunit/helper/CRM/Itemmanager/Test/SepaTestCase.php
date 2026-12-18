<?php

/**
 * Base for tests of the SEPA payment assignment: a member with instalments
 * (contributions of a membership) and SEPA contributions of a mandate.
 */
abstract class CRM_Itemmanager_Test_SepaTestCase extends CRM_Itemmanager_Test_SeededTestCase {

  /** @var int */
  protected $contactId;

  /** @var int */
  protected $financialTypeId;

  /** @var int */
  protected $membershipId;

  /** @var int */
  protected $mandateRecurId;

  /** @var string */
  protected $mandateReference;

  public function setUp(): void {
    parent::setUp();
    $this->financialTypeId = (int) CRM_Core_DAO::singleValueQuery(
      "SELECT id FROM civicrm_financial_type WHERE name = 'Member Dues'");
    $this->contactId = $this->createMember('Sepa', 'Mitglied');
    $this->membershipId = $this->createMembership($this->contactId);
    [$this->mandateRecurId, $this->mandateReference] = $this->createMandate($this->contactId);
  }

  protected function createMember(string $first, string $last): int {
    return (int) \Civi\Api4\Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', $first)
      ->addValue('last_name', $last)
      ->execute()->first()['id'];
  }

  protected function createMembership(int $contactId): int {
    CRM_Core_DAO::executeQuery(
      "INSERT INTO civicrm_membership (contact_id, membership_type_id, status_id, join_date, start_date, end_date, is_test, is_override)
       SELECT %1, %2, id, %3, %3, %4, 0, 0 FROM civicrm_membership_status WHERE name = 'Current'", [
        1 => [$contactId, 'Integer'],
        2 => [$this->seedIds['membership_type'][0], 'Integer'],
        3 => [date('Y-01-01'), 'String'],
        4 => [date('Y-12-31'), 'String'],
      ]);
    return (int) CRM_Core_DAO::singleValueQuery('SELECT LAST_INSERT_ID()');
  }

  /**
   * A recurring SEPA mandate with its recurring contribution.
   *
   * @return array [recurring contribution id, mandate reference]
   */
  protected function createMandate(int $contactId): array {
    $recur = civicrm_api3('ContributionRecur', 'create', [
      'contact_id' => $contactId,
      'amount' => 100,
      'currency' => 'EUR',
      'frequency_unit' => 'month',
      'frequency_interval' => 1,
      'financial_type_id' => $this->financialTypeId,
      'contribution_status_id' => 'In Progress',
      'start_date' => date('Y-01-01'),
    ]);
    $reference = 'UT-SEPA-' . $recur['id'];
    CRM_Core_DAO::executeQuery(
      "INSERT INTO civicrm_sdd_mandate (reference, source, type, status, entity_table, entity_id, contact_id, date, iban, bic)
       VALUES (%1, 'Unittest', 'RCUR', 'RCUR', 'civicrm_contribution_recur', %2, %3, %4, 'DE02120300000000202051', 'BYLADEM1001')", [
        1 => [$reference, 'String'],
        2 => [$recur['id'], 'Integer'],
        3 => [$contactId, 'Integer'],
        4 => [date('Y-01-01'), 'String'],
      ]);
    return [(int) $recur['id'], $reference];
  }

  /** First day-of-month date, $monthsAgo months back, on the given day. */
  protected function day(int $monthsAgo, int $day = 1): string {
    return date('Y-m-', strtotime("first day of -$monthsAgo months")) . sprintf('%02d', $day) . ' 00:00:00';
  }

  /** An instalment: open contribution of the membership. */
  protected function rate(string $date, float $amount, ?int $contactId = NULL, ?int $membershipId = NULL): int {
    $contribution = civicrm_api3('Contribution', 'create', [
      'contact_id' => $contactId ?: $this->contactId,
      'financial_type_id' => $this->financialTypeId,
      'total_amount' => $amount,
      'receive_date' => $date,
      'contribution_status_id' => 'Pending',
      'is_pay_later' => 1,
    ]);
    CRM_Core_DAO::executeQuery(
      'INSERT INTO civicrm_membership_payment (membership_id, contribution_id) VALUES (%1, %2)',
      [1 => [$membershipId ?: $this->membershipId, 'Integer'], 2 => [$contribution['id'], 'Integer']]);
    return (int) $contribution['id'];
  }

  /** A SEPA contribution of the mandate. */
  protected function sdd(string $date, float $amount, string $status = 'Completed', ?int $contactId = NULL, ?int $recurId = NULL): int {
    $contribution = civicrm_api3('Contribution', 'create', [
      'contact_id' => $contactId ?: $this->contactId,
      'financial_type_id' => $this->financialTypeId,
      'total_amount' => $amount,
      'receive_date' => $date,
      'contribution_status_id' => $status,
      'contribution_recur_id' => $recurId ?: $this->mandateRecurId,
    ]);
    return (int) $contribution['id'];
  }

  protected function service(?int $contactId = NULL): CRM_Itemmanager_Service_SepaLink {
    return new CRM_Itemmanager_Service_SepaLink($contactId ?: $this->contactId, $this->financialTypeId);
  }

  protected function contributionField(int $id, string $field) {
    return CRM_Core_DAO::singleValueQuery("SELECT $field FROM civicrm_contribution WHERE id = %1", [1 => [$id, 'Integer']]);
  }

  protected function statusName(int $contributionId): string {
    return (string) CRM_Core_PseudoConstant::getName('CRM_Contribute_BAO_Contribution', 'contribution_status_id',
      $this->contributionField($contributionId, 'contribution_status_id'));
  }

  /** Payments booked on a contribution: list of [trxn_id, total_amount]. */
  protected function payments(int $contributionId): array {
    $rows = [];
    $dao = CRM_Core_DAO::executeQuery("
      SELECT ft.trxn_id, ft.total_amount, ft.trxn_date
      FROM civicrm_entity_financial_trxn eft
      INNER JOIN civicrm_financial_trxn ft ON ft.id = eft.financial_trxn_id
      WHERE eft.entity_table = 'civicrm_contribution' AND eft.entity_id = %1 AND ft.is_payment = 1
      ORDER BY ft.id", [1 => [$contributionId, 'Integer']]);
    while ($dao->fetch()) {
      $rows[] = ['trxn_id' => $dao->trxn_id, 'amount' => (float) $dao->total_amount, 'date' => $dao->trxn_date];
    }
    return $rows;
  }

}
