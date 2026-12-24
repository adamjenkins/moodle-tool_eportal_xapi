@tool @tool_eportal_xapi
Feature: Study-log sync settings and monitoring page
  In order to run the MEXCBT study-log sync
  As an administrator
  I need to save the settings and see the sync status

  Scenario: Save the settings and view the status page
    Given I log in as "admin"
    And I navigate to "Plugins > Admin tools > Learning e-portal study-log sync (MEXCBT xAPI) > Study-log sync settings" in site administration
    And I set the field "Enable study-log sync" to "1"
    And I set the field "MEXCBT token URL" to "http://127.0.0.1:8301/api/Lti/AccessToken/{portalid}"
    And I set the field "Portal ID" to "portal-0001"
    And I set the field "MEXCBT study-log URL" to "http://127.0.0.1:8301/v2/xAPI/statements"
    And I press "Save changes"
    Then I should see "Changes saved"
    And the field "MEXCBT token URL" matches value "http://127.0.0.1:8301/api/Lti/AccessToken/{portalid}"
    When I visit "/admin/tool/eportal_xapi/index.php"
    Then I should see "Study-log sync status"
    And I should see "unverified against the real MEXCBT"
    And I should see "MEXCBT study-log API"
    And I should see "Stored statements"
    And I should see "Never"
    And I should not see "Study-log sync is turned off"
    And "Fetch study logs now" "button" should exist

  Scenario: The reasons table is printed inside the status page, under its heading
    Given the following "tool_eportal_xapi > skipped statements" exist:
      | reason       |
      | lrs_disabled |
      | lrs_disabled |
    And I log in as "admin"
    When I visit "/admin/tool/eportal_xapi/index.php"
    Then "Reasons for failed and skipped statements" "text" should appear before "lrs_disabled" "text"
    And "#page-header" "css_element" should appear before "lrs_disabled" "text"
    And I should see "2" in the "lrs_disabled" "table_row"

  Scenario: A manager sees the status page but cannot run the sync
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Manager   | One      | manager1@example.com |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    When I log in as "manager1"
    And I visit "/admin/tool/eportal_xapi/index.php"
    Then I should see "Study-log sync status"
    And I should see "Study-log sync is turned off"
    And "Fetch study logs now" "button" should not exist
