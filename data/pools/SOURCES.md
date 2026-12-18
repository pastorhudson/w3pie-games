# Question pool sources

The pools are public domain, released by the NCVEC Question Pool Committee
(https://ncvec.org/).

| File | Pool | Valid | Errata through | hamstudy.org code | Questions |
| --- | --- | --- | --- | --- | ---: |
| technician.json | Technician 2026–2030 (Element 2) | 2026-07-01 to 2030-06-30 | 2026-02-19 | E2_2026 | 409 |
| general.json | General 2023–2027 (Element 3) | 2023-07-01 to 2027-06-30 | 2026-02-04 | E3_2023 | 423 |
| extra.json | Amateur Extra 2024–2028 (Element 4) | 2024-07-01 to 2028-06-30 | 2026-02-04 | E4_2024 | 599 |

The JSON was converted with `tools/build_pools.py` from the machine-readable
copies at https://github.com/N4ZXI/ham-bone-pools (commit a702357, Dec 12 2026),
which that project builds from the official NCVEC .docx files. Withdrawn Extra
questions (E9E10, E2A13, E6D07, E4D05) are not included. A sample of questions
was checked by hand against hamstudy.org.

## When the pools change

The General pool is replaced on July 1, 2027, and the Extra pool on July 1, 2028.
When that happens:

1. Get the new pool JSON (or rebuild it from the NCVEC .docx).
2. Update `POOLS` in `tools/build_pools.py` with the new pool id and the
   hamstudy.org pool code (for example `E3_2027`).
3. Run `python3 tools/build_pools.py <folder with pool json> data/pools`.
4. Run the tests and release a new plugin version.

Puzzles that were already made keep their saved clues and answers.
