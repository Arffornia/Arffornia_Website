#!/usr/bin/env python3
"""Writes resources/content-facts/reach.json and world.json, the facts `content:facts` cannot read from a dump alone.

reach.json: the earliest progression stage a player can hold each item at, following every recipe of the pack
(`Pack.reach` of Arffornia/docs scripts/recipe_graph.py), once with the whole pack and once with the core mods only,
from a dump of the demo pack, which holds the core mods and their libraries.
world.json: from the pack's jars, the advancements, the items a loot table or loot modifier can drop, and the biomes
the Adventuring Time advancement counts.

    python3 -I scripts/content/world_facts.py --docs ../docs --dump <dump dir> --core-dump <demo pack dump> \
        --model <model.json> --mods <pack mods folder> --minecraft <1.21.1 client jar>
"""
import argparse
import collections
import contextlib
import hashlib
import importlib.util
import io
import json
import pathlib
import re
import sys
import tempfile
import zipfile

ROOT = pathlib.Path(__file__).resolve().parents[2]
ADVANCEMENT = re.compile(r"^data/([^/]+)/advancements?/(?!recipes/)(.+)\.json$")
LOOT = re.compile(r"^data/[^/]+/(loot_tables?|loot_modifiers)/.+\.json$")
ADVENTURING_TIME = "minecraft:adventure/adventuring_time"
MAX_STAGE = 11


def recipe_graph(docs: pathlib.Path):
    sys.dont_write_bytecode = True
    spec = importlib.util.spec_from_file_location("recipe_graph", docs / "scripts/recipe_graph.py")
    module = importlib.util.module_from_spec(spec)
    sys.modules["recipe_graph"] = module
    spec.loader.exec_module(module)
    return module


def grouped(ids) -> dict[str, list[str]]:
    out = collections.defaultdict(list)
    for id_ in sorted(ids):
        namespace, path = id_.split(":", 1)
        out[namespace].append(path)
    return dict(out)


def load_graph(rg, docs: pathlib.Path, dump: pathlib.Path) -> dict:
    """What `recipe_graph.py compact` writes, with the items world-sources.json proves on top of those of the docs:
    whatever neither lists nor a recipe makes is out of reach."""
    with tempfile.TemporaryDirectory() as tmp:
        out = pathlib.Path(tmp, "graph.json")
        equivalents = docs / "docs/specs/017-progression-model/staged-equivalents.json"
        with contextlib.redirect_stdout(io.StringIO()):
            rg.main(["compact", str(dump), "-o", str(out), "--equivalents", str(equivalents)])
        graph = rg.load_graph(out)
    found = json.loads((ROOT / "resources/content/world-sources.json").read_text())["items"]
    graph["sources"] += [item for item, source in found.items() if source["stage"] == 0]
    return graph


def on_pack(model: dict, items: set[str]) -> dict:
    """The model on a pack that lacks some of its mods: `Pack` cannot place an item its dump does not know."""
    def held(entries):
        return [e for e in entries or [] if e["item"] in items]

    return {
        **model,
        "stages": [{**s, "module": held(s.get("module"))} for s in model.get("stages", [])],
        "milestones": [{**m, "unlocks": held(m["unlocks"]),
                        "validation": {**(m.get("validation") or {}), "items": held((m.get("validation") or {}).get("items"))}}
                       for m in model["milestones"]],
    }


def item_ids(rg, graph: dict) -> set[str]:
    return {id_ for id_, kind in (e[:2] for e in graph["entries"]) if kind == rg.ITEM}


def reach(rg, graph: dict, model: dict, wanted: set[str], listed: set[str]) -> dict[str, dict[str, list[str]]]:
    held = item_ids(rg, graph)
    model = on_pack(model, held)
    pack = rg.Pack(graph, model, unwrapped_equivalents=False, mod_locks=True)
    first: dict[str, int] = {}
    for stage in range(MAX_STAGE + 1):
        done = frozenset(m["key"] for m in model["milestones"] if m["stage"] <= stage)
        available = pack.reach(done | (rg.stage_tokens(stage) if stage else frozenset()))
        for i, (id_, kind) in enumerate(e[:2] for e in graph["entries"]):
            if kind == rg.ITEM and available[i]:
                first.setdefault(id_, stage)
    by_stage = collections.defaultdict(set)
    for id_ in held | listed:
        if id_.split(":")[0] in wanted and first.get(id_) != 0:
            by_stage[str(first[id_]) if id_ in first else "never"].add(id_)
    return {stage: grouped(by_stage[stage]) for stage in sorted(by_stage, key=lambda s: (s == "never", s.zfill(2)))}


def scan(archive: zipfile.ZipFile, advancements: set, drops: set, biomes: list, depth: int = 0) -> None:
    for name in archive.namelist():
        if name.endswith(".jar") and depth < 2:
            scan(zipfile.ZipFile(io.BytesIO(archive.read(name))), advancements, drops, biomes, depth + 1)
        elif match := ADVANCEMENT.match(name):
            advancements.add(f"{match[1]}:{match[2]}")
            if f"{match[1]}:{match[2]}" == ADVENTURING_TIME:
                biomes.append(set(json.loads(archive.read(name))["criteria"]))
        elif LOOT.match(name):
            drops.update(re.findall(r'"(?:name|item)"\s*:\s*"([a-z0-9_.-]+:[a-z0-9_./-]+)"', archive.read(name).decode("utf-8", "replace")))


def write(path: pathlib.Path, document: dict) -> None:
    lines = []
    for key, value in document.items():
        if isinstance(value, dict) and all(isinstance(v, (dict, list)) for v in value.values()):
            inner = ",\n".join(f"    {json.dumps(k)}: {json.dumps(v, separators=(',', ':'))}" for k, v in value.items())
            lines.append(f"  {json.dumps(key)}: {{\n{inner}\n  }}")
        else:
            lines.append(f"  {json.dumps(key)}: {json.dumps(value)}")
    path.write_text("{\n" + ",\n".join(lines) + "\n}\n")


def sha256(path: pathlib.Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    for name in ("docs", "dump", "core-dump", "model", "mods", "minecraft"):
        parser.add_argument(f"--{name}", type=pathlib.Path, required=True)
    parser.add_argument("--out", type=pathlib.Path, default=ROOT / "resources/content-facts")
    args = parser.parse_args()

    paths = json.loads((ROOT / "resources/paths/paths.json").read_text())
    core = paths["core_mods"]
    wanted = {*paths["shared_mods"], *(mod for path in paths["paths"] for mod in path["mods"])}

    rg = recipe_graph(args.docs)
    graph, core_graph = load_graph(rg, args.docs, args.dump), load_graph(rg, args.docs, args.core_dump)
    model = json.loads(args.model.read_text())
    write(args.out / "reach.json", {
        "format": "arffornia.content-reach/1",
        "model_sha256": sha256(args.model),
        "recipes_sha256": sha256(args.dump / "recipes.jsonl"),
        "core_recipes_sha256": sha256(args.core_dump / "recipes.jsonl"),
        "core_mods": core,
        "pack": reach(rg, graph, model, wanted, set()),
        "core": reach(rg, core_graph, model, wanted, item_ids(rg, graph)),
    })

    advancements, drops, biomes = set(), set(), []
    jars = sorted(args.mods.glob("*.jar"))
    for jar in [args.minecraft, *jars]:
        with zipfile.ZipFile(jar) as archive:
            scan(archive, advancements, drops, biomes)
    write(args.out / "world.json", {
        "format": "arffornia.content-world/1",
        "jars": len(jars),
        # Mods replace the vanilla advancement, and which one loads last is not known here: the smallest list is safe.
        "biomes": min(len(b) for b in biomes),
        "advancements": grouped(advancements),
        "drops": grouped(d for d in drops if d.split(":")[0] in wanted),
    })


if __name__ == "__main__":
    main()
