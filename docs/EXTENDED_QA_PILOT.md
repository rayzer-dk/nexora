# Extended QA pilot

This branch is based on the 4.0.26 candidate without altering its publication SHA.
Three stable PHP runtimes run a real disposable MySQL recovery roundtrip with synthetic binary, Unicode and nullable fields, managed-file restoration and corrupt archive rejection. Existing rollback, update safety, runtime failure policy, multistore and scheduler contract checks run explicitly. These are not a full production-shop backup or a measured service-outage test.

Separate locked Twig and Twig 4.0.0-beta1 jobs compare dependency resolution, actual Symfony container and template lint, and PHPUnit. The beta is installed only in the CI workspace; no production lockfile is changed. A dependency-resolution failure is useful compatibility evidence, not a reason to bypass Composer constraints.

After review of actual results, migrate useful stable gates into the mandatory release suite. The preview must not block stable production releases.
