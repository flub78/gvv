# Command fix-phpunit

Fixes issues related to PHPUnit tests, such as test failures, flakiness, or configuration problems.

## Steps
1. check build/logs/*junit*xml for failing tests
2. chose one of the failing tests to fix
3. read the test file and understand the test logic
4. identify the root cause of the failure (e.g., application bug, database state left by another test, fixture or environment problem)
5. Fix the cause. Change the test only when the test itself is wrong (setup, fixtures, environment) or the expected behavior has changed, and say so explicitly; never weaken it to make it pass (see "Never game the tests" in CLAUDE.md). If the failure is an application code error, ask for confirmation before fixing the application.
6. run the test suite to ensure the fix resolves the issue and does not introduce new failures