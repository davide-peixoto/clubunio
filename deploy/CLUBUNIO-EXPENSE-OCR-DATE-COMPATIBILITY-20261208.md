# Receipt date compatibility — 08.12.2026

The explicitly authorized synthetic DEV diagnostic confirmed that OpenAI completed
the request with the reviewed `gpt-6-luna` model and a valid seven-field structured
response. It extracted CHF42.30 and SFV match123456 correctly, but returned the
printed Swiss date `07.12.2026`. The previous schema allowed any date string while
the parser required ISO `YYYY-MM-DD`, so parsing rejected the otherwise valid result.
This was not a missing key, provider outage, model alias or opponent-field failure.

The schema and prompt now request an ISO calendar date or null. The parser also
normalizes an explicitly dotted Swiss `D.M.YYYY`/`DD.MM.YYYY` date after validating
the calendar components. Ambiguous slash formats, missing components and invalid
calendar dates remain rejected. Currency, confidence, model and provenance checks
are unchanged; no opponent, game type or expense type is automatically assigned.

`tests/Fixtures/openai-expense-swiss-date.json` is a sanitized replay fixture
reconstructed from the observed structured synthetic values and standard response
envelope, not a retained wire response. Local replay verifies CHF42.30, ISO
`2026-12-07` and match123456 with zero provider calls. The public diagnostic summary
is kept separate from this fix commit; credentials, headers and wire bodies were
not retained. The two explicitly authorized attempts retain their existing usage
journal entries (51 and50 micro-USD); no automatic paid retry is performed.

For the already deployed DEV code, prepare the patch with the explicit deployed
baseline `9ee56facf6787952a9b43e4e98a7343240745b27` as the third builder argument:

```text
python tools/build-expense-share-release.py dev <fix-commit> 9ee56facf6787952a9b43e4e98a7343240745b27
```

Stage/PROD retain the default `c1aca5f7` baseline while they remain at that native
source state. Both revisions are resolved to full commit IDs and the builder
requires the baseline to be an ancestor of the candidate. File whitelists, native
before hashes, protected configuration checks and PROD release gates remain in force.
Full backend checks and fresh pinned native copy proofs are required for the fix.

The same patch corrects catalogue persistence for the explicit referee/laundry
classification. Catalogue saves now validate and retain `match_category`, allow
explicit clearing, and preserve an existing category when older clients omit it.
Invalid categories roll back without changing the catalogue or audit. The release
manifest includes `CatalogService` and binds its native candidate hash alongside
the existing runtime sources (38 files, nine runtime source hashes).
