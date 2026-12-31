#!/usr/bin/env python3
"""Convert NCVEC question pools into the JSON files the plugin reads.

Input: a folder of pool JSON files in the Ham Bone layout
(https://github.com/N4ZXI/ham-bone-pools, pools/<id>.json), which are built
from the official NCVEC .docx releases. Output: data/pools/<level>.json.

Usage:
    python3 tools/build_pools.py /path/to/ham-bone-pools/pools data/pools

Standard library only. Re-run it when NCVEC releases a new pool or errata,
then update POOLS below with the new pool ids and hamstudy.org pool codes.
"""
import json
import sys
from pathlib import Path

# level -> (source pool id, hamstudy.org pool code)
POOLS = {
    "technician": ("technician-2026-2030", "E2_2026"),
    "general": ("general-2023-2027", "E3_2023"),
    "extra": ("extra-2024-2028", "E4_2024"),
}


def convert(src: dict, level: str, hamstudy_pool: str) -> dict:
    questions = []
    for q in src["questions"]:
        answers = q["answers"]
        correct = int(q["correct"])
        if not (0 <= correct < len(answers)):
            raise ValueError(f"{q['id']}: correct index out of range")
        questions.append({
            "id": q["id"],
            "question": " ".join(q["question"].split()),
            "answer": " ".join(answers[correct].split()),
            "choices": [" ".join(answer.split()) for answer in answers],
            "figure": q.get("figure"),
        })
    return {
        "schema": 1,
        "level": level,
        "name": src["name"],
        "licenseClass": src["licenseClass"],
        "element": src["element"],
        "validFrom": src["validFrom"],
        "validUntil": src["validUntil"],
        "errataThrough": src.get("updated"),
        "hamstudyPool": hamstudy_pool,
        "source": "NCVEC Question Pool Committee (public domain)",
        "questions": questions,
    }


def main() -> int:
    if len(sys.argv) != 3:
        print(__doc__)
        return 2
    src_dir, out_dir = Path(sys.argv[1]), Path(sys.argv[2])
    out_dir.mkdir(parents=True, exist_ok=True)
    for level, (pool_id, hamstudy_pool) in POOLS.items():
        src = json.loads((src_dir / f"{pool_id}.json").read_text(encoding="utf-8"))
        data = convert(src, level, hamstudy_pool)
        out = out_dir / f"{level}.json"
        out.write_text(json.dumps(data, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
        print(f"{out}: {len(data['questions'])} questions ({data['name']})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
