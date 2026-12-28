<?php
declare(strict_types=1);

namespace STS\Tests;

require_once __DIR__ . '/fixtures.php';
require_once __DIR__ . '/domain_and_school.php';
require_once __DIR__ . '/tracking_and_security.php';
require_once __DIR__ . '/teacher_enrollment_mail.php';
require_once __DIR__ . '/v3_backend_enterprise.php';
require_once __DIR__ . '/automation.php';
require_once __DIR__ . '/ordinary_workflows.php';
require_once __DIR__ . '/class_roster.php';

require_once __DIR__ . '/monthly_attendance.php';

require_once __DIR__ . '/account_lifecycle.php';
require_once __DIR__ . '/interviews.php';
require_once __DIR__ . '/placement_desk.php';

$results = [
    runClassRosterSuite(),
    runAccountLifecycleSuite(),
    runMonthlyAttendanceSuite(),
    runDomainAndSchoolSuite(),
    runTrackingAndSecuritySuite(),
    runTeacherEnrollmentMailSuite(),
    runV3BackendEnterpriseSuite(),
    runAutomationSuite(),
    runOrdinaryWorkflowsSuite(),
    runInterviewsSuite(),
    runPlacementDeskSuite(),
];

$totalPassed = 0;
$totalFailed = 0;
$totalAssertions = 0;

foreach ($results as $res) {
    $totalPassed += $res['passed'];
    $totalFailed += $res['failed'];
    $totalAssertions += $res['assertions'];
}

echo "\n" . str_repeat('-', 56) . "\n";
echo sprintf(
    "TOTAL PHP TESTS: %d passed, %d failed (%d assertions)\n",
    $totalPassed,
    $totalFailed,
    $totalAssertions
);

exit($totalFailed > 0 ? 1 : 0);
