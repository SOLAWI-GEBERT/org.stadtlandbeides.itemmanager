<?php

/**
 * Base class for the suites that need the seeded price set.
 *
 * Kept for the existing test classes. The seed is created for every test and
 * rolled back with the test transaction (see CRM_Itemmanager_Test_SeededTestCase).
 */
abstract class CRM_Itemmanager_Test_SuiteSeededTestCase extends CRM_Itemmanager_Test_SeededTestCase {

}
