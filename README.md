# Lesson Path: a course plugin for WordPress that gets the hard parts right

[![CI](https://github.com/codeROCK-IZZY/lesson-path/actions/workflows/ci.yml/badge.svg)](https://github.com/codeROCK-IZZY/lesson-path/actions/workflows/ci.yml)

Courses, lessons, quizzes, drip schedules and certificates, as three blocks and a small REST API. The features are ordinary. What isn't ordinary is the four places where learning plugins usually fail, each tested against a version built the common way:

| | Built the common way | Lesson Path |
|---|---|---|
| Quiz answers a learner can read from the page or REST API | **2 of 2 quizzes**, and the leaked answers pass | **0 of 2** |
| Certificates issued when one learner submits the final quiz from 40 tabs at once | **13** | **1** |
| Certificates a stranger finds by counting IDs 1 to 60 (with learner names) | **13** | 0 of 300 random guesses |
| A database row edited to put someone else's name on a certificate | shown as genuine | **rejected** |
| Dripped lessons that open at local midnight on the right day (10,000 enrolments, 4 time zones) | **0%**; 301 are an hour off after a daylight-saving change, 9 open on the wrong day | **100%** |

The "common way" is in [tests/integration/naive.php](tests/integration/naive.php). It's a must-use plugin loaded only in the test container. It sends quiz data with answers to the browser for grading in JavaScript, numbers certificates 1, 2, 3, and issues certificates with "check if there is one, then insert".

| Course outline | Quiz feedback | Certificate check |
|---|---|---|
| ![Course outline with progress](docs/images/course.png) | ![Quiz with wrong answers outlined](docs/images/quiz.png) | ![Certificate check page](docs/images/verify.png) |

## How each one works

**Answers never reach the browser.** Quiz definitions are lesson meta registered with `show_in_rest => false`. The quiz block renders `Quiz::public_view()`, which has questions and options and nothing else. Grading happens in `POST /lessons/{id}/quiz`. A wrong attempt is told *which* questions were wrong, not what the right options were, so failing once doesn't hand over the answers. Attempts can be capped per quiz.

**Exactly one certificate.** Progress and certificates live in their own tables, with the "exactly once" rules as database keys: one row per learner and lesson, and one certificate per learner and course. Issuing is `INSERT IGNORE`, then read back, so the request that loses a race returns the winner's certificate.

**Certificates can't be guessed or edited.** A code is 100 bits of an HMAC-SHA256 over learner, course and issue time, keyed with a per-site secret: `KVPNZ-B92QT-8C8EQ-UJG8N`. It has no 0/O or 1/I, and typed codes are normalised. The public check page looks the code up *and* recomputes the HMAC, so a row edited in the database fails the check.

**Drip at local midnight.** "Opens 7 days after enrolment" means at 00:00 site time on the seventh calendar day. It's computed with `DateTimeImmutable` in the site's timezone, not as `enrolled_at + 7 × 86400`, which opens at whatever time of day the learner enrolled and shifts by an hour across a daylight-saving change.

## Found by the tests

- **Deadlocks under load.** The first integration run gave the right answer (one certificate from 40 simultaneous submissions), but MariaDB logged "Deadlock found when trying to get lock" for the losing requests. Concurrent `INSERT IGNORE`s of the same key take shared locks that can deadlock in InnoDB, and the losers got a database error instead of "already there". Both inserts now take a short MySQL named lock (`GET_LOCK`) for their key first. The unique key is still what guarantees one row, and the lock only makes the requests queue. The test fails on any PHP notice or database error in the log, which is how this surfaced.
- **The seed script broke under WP-CLI.** `wp eval-file` can't run a file that starts with `declare(strict_types=1)`.

## Blocks and API

- `lesson-path/outline`: lessons with Done or "Opens 23 March", a progress bar, and an Enrol button (or a log-in link).
- `lesson-path/quiz`: the lesson's quiz, graded by the server; questions answered wrongly are outlined.
- `lesson-path/verify`: a plain GET form anyone can use, and linkable: `/verify/?lp_code=...`.

| Route | Who | Does |
|---|---|---|
| `POST /lesson-path/v1/courses/{id}/enroll` | logged in, REST nonce | enrols (idempotent) |
| `POST /lesson-path/v1/lessons/{id}/complete` | enrolled, lesson open | completes a lesson with no quiz |
| `POST /lesson-path/v1/lessons/{id}/quiz` | enrolled, lesson open | grades; passing completes the lesson and may issue the certificate |
| `GET /lesson-path/v1/certificates/{code}` | anyone | genuine or not, with name, course and date |

Lesson content is hidden from learners who aren't enrolled or whose lesson hasn't opened yet. The page says when it opens.

## Running it

```
composer install
vendor/bin/phpunit                      # quiz grading, certificate codes, drip across DST
vendor/bin/phpcs && vendor/bin/phpstan  # WordPress coding standards, PHPStan level 8
php eval/run.php --gate                 # drip schedule evaluation
bash tests/integration/run.sh           # WordPress + MariaDB in Docker: every row of the table above
```

CI runs all of it, with the integration test on WordPress 6.5 (the oldest supported) and the latest release.

## Limitations

- One quiz per lesson, single- and multiple-choice only. No question banks or randomisation.
- No payments, memberships or cohorts. Anyone logged in can enrol in any published course.
- Certificates are a verifiable code and page, not a PDF.
- The guessing test tries 300 codes, not 2^100. Its job is to show there's no sequence to walk; the code length is what makes guessing infeasible.
- Changing the site secret (`lp_secret` option) invalidates every issued certificate. That's deliberate, but it means the secret must be backed up with the database.

## License

GPL-2.0-or-later, like WordPress.
