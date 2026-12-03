# Legacy account matching inspection

**Clyde Drilon was found in both databases.** The matching service excludes legacy ID 89 because it is marked as a group account (`isgroup = 1`). The operational mapping also has state `group`, which independently fails the individual-linking query. No historical association or reservation exists for the identity.

## Stored records

| Field | Original `docrxzp_pal_db.dr_users` | Imported `docroute_v2.legacy_users` |
|---|---|---|
| ID | 89 | 89 |
| First name | Clyde | Clyde |
| Middle name | Gabo | Gabo |
| Last name | Drilon | Drilon |
| Legacy composite name field | Empty | Empty |
| Designation | Hr Assistant | Hr Assistant |
| Department | ISD | ISD |
| Historical status | For Approval | For Approval |
| Legacy type | NULL | NULL |
| Group flag | 1 | 1 |

Searching by normalized first name alone returned one row in each database. Searching by normalized last name alone also returned one row in each. Both searches identified the same row. The first and last name are also exact as stored, with no case or whitespace differences. The middle name Gabo produces the submitted initial G. The submitted designation HR Assistant normalizes to the stored Hr Assistant. ISD resolves to active department ID 6, Institutional Services Department.

The operational name search found only user **87**, including searches by each structured name and a check of the composite names. Its stored name is Clyde Gabo Drilon. The structured middle initial is G, designation is Hr Assistant and department is ISD. It is an inactive employee-role placeholder, with no Google link, email verification or completed profile. Mapping 89 to 87 has state `group`, legacy login disabled, and no credential or email migration timestamps. No association or reservation row references historical ID 89 or operational ID 87. No onboarding request referenced either ID or contained the matching structured profile. A differently named current Google account cannot be identified from the submitted details alone.

The archive references identity 89 as author on 4 documents, sender on 61 logs and receiver on 481 logs. Those counts indicate historical use of the identity. They do not establish that the group flag is erroneous or that an individual owns those records.

## Search reproduction

`GoogleOnboardingController::find` validates the submitted profile and calls `LegacyRecordLinks::candidates`. The service first queries eligible historical identities, then compares normalized names and the middle initial in PHP. The results controller runs the query again and intersects it with the session’s original candidate tokens. The table below anchors the eligibility query to the one exact-name record so the failing predicate is visible. Actual service execution applies eligibility before the PHP name comparisons.

| Cumulative condition, starting with the name match | Candidates |
|---|---:|
| Normalized first and last name match | 1 |
| Identity mapping exists | 1 |
| Mapped operational user exists | 1 |
| Individual source identity, `l.isgroup = 0` | **0** |
| Historical status is Active or For Approval | 0 |
| Legacy type is other than admin | 0 |
| Mapping state is unverified | 0 |
| Legacy login disabled | 0 |
| No migrated legacy credential | 0 |
| Mapped operational user disabled | 0 |
| Mapped role is employee | 0 |
| Mapped operational user has no Google subject | 0 |
| Mapped email is a DocRoute placeholder | 0 |
| Identity unreserved or reserved by the current user | 0 |
| Final service output after the name and middle-initial checks | **0** |

Independently of the group filter, For Approval passes the status check, NULL passes the source role check, and the empty reservation passes the reservation check. The record still fails the mapping-state requirement because the stored state is `group`. The production candidate method returned zero using G, a blank middle initial, and X with the other submitted fields fixed. With G, it returned zero for guest onboarding, the mapped ID as a filter probe, and an unrelated caller ID. The latter probes exercised the query argument without signing in as either ID.

First and last names must each match exactly after case, whitespace and common punctuation normalization. The middle initial can exclude a candidate when both sides provide a value and their initials differ. Designation and department only affect ranking. The Google email is used to establish the caller's current identity. It is not a historical name-match criterion. The mapped historical user's own placeholder email and lack of a Google binding are eligibility checks. The current user ID also allows the service to rediscover that caller’s own reserved identity for relinking. Here there is no reservation, and changing the caller cannot override the group filters.

## No-match interface

The results view always offers **Review Profile Details** for an empty result. **Continue as New User** is rendered only for a guest with a restricted first-time onboarding session. A signed-in employee searching from **Profile Settings → Link Previous Records** already has a current account, so only **Review Profile Details** is expected when no matches are available. The observed controls are consistent with that path. The active browser session was not inspected, so the requesting Google account and exact route were not independently confirmed.

The current message conflates an absent record with a record that is unavailable for individual linking. This case is **record found, imported, mapped, and unavailable for personal linking**. A missing import, a designation mismatch, an email mismatch and a prior association do not explain it.

## Recommended correction

Keep first and last names as the primary, case-insensitive, whitespace-normalized discovery criteria. The code already does that. Department and designation already serve as supporting information. Consider ranking by middle initial instead of dropping candidates solely on an initial mismatch, while requiring independent evidence for any historical access decision. That change would have no effect on this group record.

Separate discovery from individual claim eligibility. An exact name with a restricted identity could yield a privacy-safe **No eligible individual account available** message, without disclosing details of the group or another employee’s association. Keep duplicate protections and historical document authorization in the claim and access paths. For Clyde Drilon, verify the group classification and its routing history against authoritative records before any controlled correction. If it represents a shared account, retain it as a group identity and use a verified individual identity for personal linking.

## References and access limits

- [Matching and eligibility](../app/Services/LegacyRecordLinks.php#L30) and [eligibility predicates](../app/Services/LegacyRecordLinks.php#L190)
- [Profile submission and results](../app/Http/Controllers/Auth/GoogleOnboardingController.php#L31) and [caller identity gates](../app/Http/Controllers/Auth/GoogleOnboardingController.php#L117)
- [Guest and signed-in routes](../routes/web.php#L38), [no-match and guest controls](../resources/views/auth/google-onboarding/matches.blade.php#L35), and [Profile Settings link](../resources/views/profile/connected-accounts.blade.php#L27)
- [Operational import group classification](../app/Services/LegacyOperationalImporter.php#L81) and [document view policy](../app/Policies/DocumentPolicy.php#L20)

The existing Laravel database connection could read both schemas in read-only transactions. Live column metadata was inspected before recording row results. Credential columns and Google subject values were excluded from row queries, and only account-state booleans were recorded. No database records, grants, application code or import state changed.
