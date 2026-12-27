<?php

use Civi\Test\HookInterface;

/**
 * Permissions of the pages and AJAX endpoints (H10, H21).
 *
 * @group headless
 */
class CRM_Itemmanager_Test_AccessTest extends CRM_Itemmanager_Test_MembershipSeededTestCase implements HookInterface {

  private array $savedServer;
  private array $savedRequest;

  public function setUp(): void {
    parent::setUp();
    $this->savedServer = $_SERVER;
    $this->savedRequest = [$_GET, $_POST, $_REQUEST];
  }

  public function tearDown(): void {
    $_SERVER = $this->savedServer;
    [$_GET, $_POST, $_REQUEST] = $this->savedRequest;
    $this->permissions(NULL);
    parent::tearDown();
  }

  private function permissions(?array $permissions): void {
    CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
    unset(Civi::$statics['CRM_Contact_BAO_Contact_Permission']);
  }

  private function call(string $method, bool $ownPage, array $request = []): void {
    $_SERVER['REQUEST_METHOD'] = $method;
    unset($_SERVER['HTTP_X_REQUESTED_WITH']);
    if ($ownPage) {
      $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    }
    $_GET = $_REQUEST = $request;
    $_POST = [];
  }

  /** Runs a page and returns its JSON answer. */
  private function answer(CRM_Core_Page $page): array {
    ob_start();
    try {
      $page->run();
      return [];
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      return $e->errorData;
    }
    finally {
      ob_end_clean();
    }
  }

  private function contactId(): int {
    return (int) \Civi\Api4\Contribution::get(FALSE)->addWhere('id', '=', (int) $this->seedIds['order'][0])
      ->addSelect('contact_id')->execute()->single()['contact_id'];
  }

  public function testChangingNeedsEditContributionsAndTheContact(): void {
    $contactId = $this->contactId();
    foreach ([
      [['access CiviCRM'], FALSE, FALSE, FALSE],
      [['access CiviCRM', 'view all contacts'], TRUE, FALSE, FALSE],
      [['access CiviCRM', 'edit all contacts'], TRUE, FALSE, FALSE],
      [['access CiviCRM', 'view all contacts', 'edit contributions'], TRUE, FALSE, TRUE],
      [['access CiviCRM', 'edit all contacts', 'edit contributions'], TRUE, TRUE, TRUE],
    ] as [$permissions, $view, $change, $changeAny]) {
      $this->permissions($permissions);
      $this->assertSame([$view, $change, $changeAny],
        [CRM_Itemmanager_Access::canView($contactId), CRM_Itemmanager_Access::canChange($contactId), CRM_Itemmanager_Access::canChange()],
        implode(', ', $permissions));
    }
    $this->assertFalse(CRM_Itemmanager_Access::canChange(0), 'no contact');
  }

  public function testEndpointsRefuseAPostFromElsewhere(): void {
    $cid = $this->contactId();
    foreach ([
      new CRM_Itemmanager_Page_FutureContributionScanStub(),
      new CRM_Itemmanager_Page_ItemMaintenanceStub(),
      new CRM_Itemmanager_Page_SyncStub(),
    ] as $page) {
      $this->call('POST', FALSE, ['cid' => $cid]);
      $this->assertSame(1, $this->answer($page)['is_error'] ?? NULL, get_class($page));
    }
    $this->call('GET', TRUE);
    $this->assertSame(1, $this->answer(new CRM_Itemmanager_Page_SyncStub())['is_error'] ?? NULL, 'no change by opening the address');
  }

  public function testEndpointsRefuseAUserWhoMayNotEditContributions(): void {
    $cid = $this->contactId();
    $this->permissions(['access CiviCRM', 'administer CiviCRM', 'edit all contacts']);
    foreach (['GET', 'POST'] as $method) {
      $this->call($method, TRUE, ['cid' => $cid]);
      $this->assertSame(1, $this->answer(new CRM_Itemmanager_Page_FutureContributionScanStub())['is_error'] ?? NULL, $method);
    }
    $this->call('POST', TRUE);
    $this->assertSame(1, $this->answer(new CRM_Itemmanager_Page_ItemMaintenanceStub())['is_error'] ?? NULL);
  }

  public function testCleanupNeedsAPostForAMembershipOfTheContact(): void {
    $cid = $this->contactId();
    $membershipId = (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_membership WHERE contact_id = %1 LIMIT 1', [1 => [$cid, 'Integer']]);
    $this->assertGreaterThan(0, $membershipId);
    $other = (int) \Civi\Api4\Contact::create(FALSE)->setValues(['contact_type' => 'Individual', 'first_name' => 'Other', 'last_name' => 'Contact'])->execute()->first()['id'];
    CRM_Core_DAO::executeQuery('SET FOREIGN_KEY_CHECKS = 0');
    CRM_Core_DAO::executeQuery('INSERT INTO civicrm_membership_payment (membership_id, contribution_id) VALUES (%1, 99999999)', [1 => [$membershipId, 'Integer']]);
    CRM_Core_DAO::executeQuery('SET FOREIGN_KEY_CHECKS = 1');
    $orphans = fn() => (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_membership_payment WHERE contribution_id = 99999999');

    foreach ([['GET', TRUE, $cid], ['POST', FALSE, $cid], ['POST', TRUE, $other]] as [$method, $ownPage, $contact]) {
      $this->call($method, $ownPage, ['cid' => $contact, 'mid' => $membershipId, 'cleanup_orphans' => '1']);
      $this->assertSame(1, $this->answer(new CRM_Itemmanager_Page_DashboardStub())['is_error'] ?? NULL);
      $this->assertSame(1, $orphans());
    }
    $this->call('POST', TRUE, ['cid' => $cid, 'mid' => $membershipId, 'cleanup_orphans' => '1']);
    $this->assertSame('ok', $this->answer(new CRM_Itemmanager_Page_DashboardStub())['status'] ?? NULL);
    $this->assertSame(0, $orphans());
  }

  public function testOrphanedPayments(): void {
    $cid = $this->contactId();
    $membershipId = (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_membership WHERE contact_id = %1 LIMIT 1', [1 => [$cid, 'Integer']]);
    $kept = (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_membership_payment WHERE membership_id = %1 LIMIT 1', [1 => [$membershipId, 'Integer']]);
    $this->assertGreaterThan(0, $kept);
    $this->assertSame([], CRM_Itemmanager_Util_OrphanedPayment::getRows($cid));
    CRM_Core_DAO::executeQuery('SET FOREIGN_KEY_CHECKS = 0');
    CRM_Core_DAO::executeQuery('INSERT INTO civicrm_membership_payment (membership_id, contribution_id) VALUES (%1, 99999998), (%1, 99999999)', [1 => [$membershipId, 'Integer']]);
    CRM_Core_DAO::executeQuery('SET FOREIGN_KEY_CHECKS = 1');

    $rows = CRM_Itemmanager_Util_OrphanedPayment::getRows($cid);
    $this->assertCount(2, $rows);
    $this->assertNotContains($kept, array_column($rows, 'empty_relation_id'));
    $stub = new CRM_Itemmanager_Page_ItemMaintenanceStub();
    $analyze = new \ReflectionMethod($stub, 'analyzeContact');
    $found = fn(int $filter) => array_values(array_filter(array_column($analyze->invoke($stub, $cid, 0, 0, $filter, '2000-01-01'), 'empty_relation_id')));
    $this->assertSame(array_column($rows, 'empty_relation_id'), $found(1), 'reported by the maintenance');
    $this->assertSame([], $found(0), 'only with the filter');

    $this->assertSame(1, CRM_Itemmanager_Util_OrphanedPayment::delete([(string) $rows[0]['empty_relation_id'], $rows[0]['empty_relation_id'], $kept, 0, 'x']));
    $this->assertSame(1, CRM_Itemmanager_Util_OrphanedPayment::deleteOfMembership($membershipId));
    $this->assertSame([], CRM_Itemmanager_Util_OrphanedPayment::getRows($cid));
    $this->assertSame($kept, (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_membership_payment WHERE id = %1', [1 => [$kept, 'Integer']]), 'payment with contribution stays');
  }

  /** Quantities below 1 are active items, not cancelled ones (H51). */
  public function testFutureScanWithDecimalQuantity(): void {
    $cid = $this->contactId();
    $contribId = (int) $this->seedIds['order'][0];
    $line = \Civi\Api4\LineItem::get(FALSE)->addWhere('contribution_id', '=', $contribId)->addWhere('price_field_value_id', 'IS NOT NULL')->addSelect('id', 'price_field_id.price_set_id', 'price_field_value_id')->execute()->first();
    $set = fn($qty) => CRM_Core_DAO::executeQuery('UPDATE civicrm_line_item SET qty = %1, line_total = %1 * unit_price WHERE id = %2', [1 => [$qty, 'Float'], 2 => [$line['id'], 'Integer']]);
    $membershipId = (int) CRM_Core_DAO::singleValueQuery('SELECT MIN(membership_id) FROM civicrm_membership_payment WHERE contribution_id = %1', [1 => [$contribId, 'Integer']]);
    $stub = new CRM_Itemmanager_Page_FutureContributionScanStub();
    $reference = fn() => (new \ReflectionMethod($stub, 'buildReferenceLineItems'))->invoke($stub, $cid, '2000-01-01')[$membershipId];
    $check = fn(array $ref) => array_values(array_filter(
      (new \ReflectionMethod($stub, 'analyzeComposition'))->invoke($stub, $cid, ['contribution_id' => $contribId, 'membership_id' => $membershipId, 'receive_date' => '2027-01-01'], $ref),
      fn($item) => (int) $item['line_id'] === (int) $line['id']
    ));

    $set(0.5);
    $half = $reference();
    $this->assertSame(0.5, $half[$line['price_field_id.price_set_id']][$line['price_field_value_id']]['qty']);
    $this->assertSame([], $check($half), 'same quantity as the template');
    $set(1);
    $found = $check($half);
    $this->assertCount(1, $found);
    $this->assertSame(0.5, $found[0]['qty_sync']['target_qty']);
    $whole = $reference();
    $set(0.5);
    $this->assertSame(1.0, $check($whole)[0]['qty_sync']['target_qty']);
    $set(0);
    $this->assertNotEmpty($check($whole)[0]['missing_item'], 'cancelled');

    // applying takes over the decimal quantity
    $set(1);
    ob_start();
    try {
      (new \ReflectionMethod($stub, 'handleUpdate'))->invoke($stub, $cid, ['basis' => 'priceset', 'syncqtylist' => [['line_id' => $line['id'], 'target_qty' => 0.5]]]);
      $this->fail('no answer');
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $this->assertSame([[], 1], [$e->errorData['errors'], $e->errorData['synced']]);
    }
    finally {
      ob_end_clean();
    }
    $after = \Civi\Api4\LineItem::get(FALSE)->addWhere('id', '=', $line['id'])->addSelect('qty', 'unit_price', 'line_total')->execute()->first();
    $this->assertEquals(0.5, $after['qty']);
    $this->assertEqualsWithDelta(0.5 * $after['unit_price'], $after['line_total'], 0.0001);
  }

  public function testFutureScanOnlyTouchesTheContactOfThePage(): void {
    $cid = $this->contactId();
    $contribId = (int) $this->seedIds['order'][0];
    $lineId = (int) \Civi\Api4\LineItem::get(FALSE)->addWhere('contribution_id', '=', $contribId)->addSelect('id')->execute()->first()['id'];
    $payId = (int) CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_membership_payment WHERE contribution_id = %1', [1 => [$contribId, 'Integer']]);
    $other = (int) \Civi\Api4\Contact::create(FALSE)->setValues(['contact_type' => 'Individual', 'first_name' => 'Other', 'last_name' => 'Contact'])->execute()->first()['id'];
    $input = [
      'viewlist' => [(string) $lineId, 'x', 0], 'cancellist' => [$lineId], 'deletelist' => $payId ? [$payId] : [],
      'syncqtylist' => [['line_id' => $lineId, 'target_qty' => 2], 'x'],
      'addlist' => [['contribution_id' => $contribId, 'price_field_value_id' => 1]],
      'filter_sync' => 1,
    ];
    $restrict = new \ReflectionMethod(CRM_Itemmanager_Page_FutureContributionScanStub::class, 'restrictToContact');
    $stub = new CRM_Itemmanager_Page_FutureContributionScanStub();

    $own = $restrict->invoke($stub, $cid, $input);
    $this->assertSame([[$lineId], [$lineId], 1, 1, 1], [$own['viewlist'], $own['cancellist'], count($own['syncqtylist']), count($own['addlist']), $own['filter_sync']]);
    $this->assertSame($payId ? [$payId] : [], $own['deletelist']);

    $foreign = $restrict->invoke($stub, $other, $input);
    foreach (['viewlist', 'cancellist', 'deletelist', 'syncqtylist', 'addlist'] as $list) {
      $this->assertSame([], $foreign[$list], $list);
    }

    // paid instalments can be corrected, cancelled ones stay as they are; analysis and applying agree
    $count = new \ReflectionMethod($stub, 'getTotalContributionCount');
    $batch = new \ReflectionMethod($stub, 'getContributionBatch');
    $reference = new \ReflectionMethod($stub, 'buildReferenceLineItems');
    foreach (['Completed' => TRUE, 'Cancelled' => FALSE, 'Pending' => TRUE] as $status => $kept) {
      CRM_Core_DAO::executeQuery('UPDATE civicrm_contribution SET contribution_status_id = %1 WHERE id = %2', [
        1 => [(int) CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', $status), 'Integer'],
        2 => [$contribId, 'Integer'],
      ]);
      $own = $restrict->invoke($stub, $cid, $input);
      foreach (['viewlist', 'cancellist', 'syncqtylist', 'addlist'] as $list) {
        $this->assertCount($kept ? 1 : 0, $own[$list], "$status: $list");
      }
      if ($payId) {
        $this->assertSame($kept, in_array($contribId, array_column($batch->invoke($stub, $cid, 0, 100, '2000-01-01'), 'contribution_id'), TRUE), $status);
        $this->assertSame(count($batch->invoke($stub, $cid, 0, 100, '2000-01-01')), $count->invoke($stub, $cid, '2000-01-01'), $status);
        $this->assertSame($kept, $reference->invoke($stub, $cid, '2000-01-01') !== [], "$status: template");
      }
    }

    // a contribution paid by somebody else for a membership of the contact belongs to the page, too
    if ($payId) {
      CRM_Core_DAO::executeQuery('UPDATE civicrm_contribution SET contact_id = %1 WHERE id = %2', [1 => [$other, 'Integer'], 2 => [$contribId, 'Integer']]);
      $this->assertSame([$lineId], CRM_Itemmanager_Access::ownLineItems($cid, [$lineId]));
      CRM_Core_DAO::executeQuery('UPDATE civicrm_contribution SET contact_id = %1 WHERE id = %2', [1 => [$cid, 'Integer'], 2 => [$contribId, 'Integer']]);
    }
  }

}
