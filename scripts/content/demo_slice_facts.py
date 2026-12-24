#!/usr/bin/env python3
"""Writes tests/fixtures/content/demo-slice.json: what the private demo keeps from a player at the start.

`mods` are the namespaces of the pack's items. `locked` are the items a milestone of the slice unlocks, `delivered` the
smallest amount a milestone asks for, `reach` the first stage a recipe of the demo pack gives an item at. An item of
these mods in neither `locked` nor `reach` is there from the start. Run it again when the slice or the demo pack changes.

    python3 -I scripts/content/demo_slice_facts.py --docs ../docs --dump <demo pack dump>
"""
import argparse
import collections
import importlib.util
import json
import pathlib
import subprocess
import sys
import tempfile

ROOT = pathlib.Path(__file__).resolve().parents[2]


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--docs", type=pathlib.Path, required=True)
    parser.add_argument("--dump", type=pathlib.Path, required=True)
    args = parser.parse_args()

    sys.dont_write_bytecode = True
    scripts = args.docs / "scripts"
    model_dir = args.docs / "docs/specs/017-progression-model"
    sys.path.insert(0, str(scripts))
    spec = importlib.util.spec_from_file_location("recipe_graph", scripts / "recipe_graph.py")
    rg = importlib.util.module_from_spec(spec)
    sys.modules["recipe_graph"] = rg
    spec.loader.exec_module(rg)

    with tempfile.TemporaryDirectory() as tmp:
        graph_file, model_file = pathlib.Path(tmp, "graph.json"), pathlib.Path(tmp, "model.json")
        subprocess.run([sys.executable, "-B", str(scripts / "recipe_graph.py"), "compact", str(args.dump), "-o", str(graph_file),
                        "--equivalents", str(model_dir / "staged-equivalents.json")], check=True, stdout=subprocess.DEVNULL)
        subprocess.run([sys.executable, "-B", str(scripts / "progression_gen.py"), str(graph_file), "-o", str(model_file),
                        "--pin", str(model_dir / "slice-2026-12.json"), "--tags", str(model_dir / "mod-tags.json"),
                        "--tutorial", str(model_dir / "stage1-tutorial.json")], check=True, stdout=subprocess.DEVNULL)
        graph, model = json.loads(graph_file.read_text()), json.loads(model_file.read_text())

    found = json.loads((ROOT / "resources/content/world-sources.json").read_text())["items"]
    graph["sources"] += [item for item, source in found.items() if source["stage"] == 0]
    pack = rg.Pack(graph, model, unwrapped_equivalents=False, mod_locks=True)
    first: dict[str, int] = {}
    for stage in range(max(m["stage"] for m in model["milestones"]) + 1):
        done = frozenset(m["key"] for m in model["milestones"] if m["stage"] <= stage)
        available = pack.reach(done | (rg.stage_tokens(stage) if stage else frozenset()))
        for i, entry in enumerate(graph["entries"]):
            if entry[1] == rg.ITEM and available[i]:
                first.setdefault(entry[0], stage)

    slice_ = json.loads((model_dir / "slice-2026-12.json").read_text())
    locked = {item: {"stage": m["stage"], "milestone": m["key"]} for m in slice_["milestones"] for item in m["unlocks"]}
    delivered: dict[str, int] = {}
    for m in model["milestones"]:
        for asked in (m.get("validation") or {}).get("items") or []:
            delivered[asked["item"]] = min(asked["count"], delivered.get(asked["item"], asked["count"]))
    mods = sorted({e[0].split(":")[0] for e in graph["entries"] if e[1] == rg.ITEM and not e[0].startswith("drive:")})
    reach = collections.defaultdict(list)
    for item in sorted(e[0] for e in graph["entries"] if e[1] == rg.ITEM):
        if first.get(item) != 0:
            reach[str(first.get(item, "never"))].append(item)

    out = ROOT / "tests/fixtures/content/demo-slice.json"
    lines = [f'  "mods": {json.dumps(mods)}']
    for name, values in (("locked", locked), ("delivered", delivered), ("reach", reach)):
        rows = ",\n".join(f"    {json.dumps(k)}: {json.dumps(v, separators=(',', ':'))}" for k, v in sorted(values.items()))
        lines.append(f"  {json.dumps(name)}: {{\n{rows}\n  }}")
    out.write_text("{\n" + ",\n".join(lines) + "\n}\n")


if __name__ == "__main__":
    main()
