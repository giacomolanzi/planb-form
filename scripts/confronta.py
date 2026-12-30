#!/usr/bin/env python3
"""La suite completa passa se falliscono esattamente le prove di fallimenti-attesi.txt.

uso: confronta.py <junit.xml> <fallimenti-attesi.txt>
"""
import sys
import xml.etree.ElementTree as ET


def nome(caso):
    file = caso.get("file", "").split("::")[0]
    file = file.split("tests/", 1)[-1]
    return f"{file} :: {caso.get('name')}"


casi = list(ET.parse(sys.argv[1]).getroot().iter("testcase"))
falliti = {nome(c) for c in casi if c.find("failure") is not None or c.find("error") is not None}
with open(sys.argv[2], encoding="utf-8") as f:
    attesi = {r.strip() for r in f if r.strip() and not r.startswith("#")}

inattesi = sorted(falliti - attesi)
passati = sorted(attesi - falliti)
for titolo, righe in (("Fallimenti NON attesi", inattesi), ("Attesi che non falliscono più", passati)):
    if righe:
        print(f"\n{titolo} ({len(righe)}):")
        print("\n".join("  " + r for r in righe))

print(f"\n{len(casi)} prove, {len(falliti)} fallite, {len(attesi)} attese.")
sys.exit(1 if inattesi or passati or not casi else 0)
