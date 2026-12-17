# Security policy

## Supported versions

Fixes land in the latest release of the newest major version only.

## Reporting a vulnerability

Report it privately through GitHub: open the repository's **Security** tab and choose
**Report a vulnerability**. Please do not open a public issue, pull request or discussion for it.

Describe what is affected, the versions you checked and how to reproduce it. You will get an
answer once the report has been looked at, and the fix is released with an advisory crediting you,
unless you ask not to be named.

## Scope

The package runs inside a project's development tooling, so the reports that matter most are:

- `composer phpunit` running something other than PHPUnit on the project, or writing outside the
  project;
- a setting under `extra.bluenostrum.phpunit` that reaches a path outside the project, or makes
  PHPUnit load code beyond what the project and its dependencies already hold.

A check that is stricter than you would like, or a behaviour the package does not document, is not a
vulnerability: open an ordinary issue for it.
