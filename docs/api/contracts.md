# Weekly contract API (for the mod)

Website half of the weekly contract, spec 033 section 2. Off by default: `ORBITAL_CONTRACT_ENABLED=true` turns it on.
Code: `app/Contracts`, numbers in `config/contracts.php`, contracts in `resources/contracts/catalogue.json`.

A contract counts what players do, with the grammar of the path quests. Nothing is handed in.

## Who does what

| Website | Mod |
|---|---|
| Picks the contract, sets the goal from playtime, ends the evenings, pays | Counts matching events per player, sends each finished crate, shows the contract |
| Decides how many crates count | Never decides; it shows the answer |

A **crate** is `target` events that match `criteria`, by one player. Players read "share" ("part" in French). No
milestone, stage or Elevator storage is written on either side.

## Rules

| Rule | Value |
|---|---|
| Goal | 5 crates per player with 30 minutes in the last 7 days, for 3 players at least and 40 at most |
| Share | One player counts for half of the goal at most (`share_max`), whatever the day: two players are always enough, one never is |
| Opening | Monday 18:00 Europe/Paris, once the goal is covered |
| Which one | The catalogue in order, skipping a contract whose `stage_at_least` one active player has not opened |
| Not covered on Monday | It stays one more week. Its goal may shrink, never grow, and never below twice what one player did, so that the half rule still holds. The second Monday closes it |
| Nobody active in 7 days | Nothing changes |
| Lift | Every day at 20:00 Europe/Paris, at most a third of the goal, rounded up, is locked in |
| Admin | `/admin/contracts` may pick the next contract of the catalogue, open it early or close the running one. Players of the closed one are paid |
| Goal covered | Only a player with no crate in may add one, and one only |
| Reward | One crate earns all of it, and more crates earn nothing more. Paid when the goal is lifted or the contract closes, on the first Monday at the latest; at once for a later first crate |

## Counting, in the mod

| Rule | Why |
|---|---|
| `criteria` and `target` are read by the quest parser (Arffornia_Mods#268). `count` is always true: add the amount of the event | One grammar |
| Keep a counter per player and contract id in the world save. At `target`, take `target` off, keep the rest, write one delivery | A restart loses nothing |
| Check `conditions` at the moment of the event | A player behind in stages does not count |
| Skip fake players (Create's Deployer and the like) and tutorial plots | Machines and replays of the tour must not fill it |
| Drop the counters of a contract once it is no longer the current one. Finished crates stay in the outbox | A first crate done in time is still paid |

Only `item_crafted` and `entity_killed` are used today; `content:check` refuses triggers one player could farm for
everyone (`machine_output` fires for every online teammate, `item_obtained` for one item dropped again and again).

## Authentication and limits

`POST` needs `Authorization: Bearer <token>` of a service account with `reward_service`, which the Minecraft account
holds. The limit is the service one: 1200 reads and 1200 writes a minute (`RATE_LIMIT_API_SERVICE`). `GET` is public; send the token
anyway, or the server shares the 60 a minute of its IP.

## `GET /api/contracts/current`

Poll once a minute, never on the server thread. Times are UTC.

```json
{
  "contract": {
    "id": 12, "key": "crew_bread", "status": "open",
    "criteria": { "trigger": "item_crafted", "item": "minecraft:bread", "count": true }, "target": 16,
    "icon": "minecraft:bread", "task": { "en": "Craft 16 loaves of bread", "fr": "Fabriquer 16 pains" },
    "name": { "en": "Bread for the orbital crew", "fr": "Du pain pour l'équipage" },
    "brief": { "en": "…", "fr": "…" },
    "goal": 15, "delivered": 8, "lifted": 5, "hold": 3, "goal_covered": false, "players": 3,
    "opened_at": "2026-12-14T17:00:00Z", "completed_at": null,
    "next_lift_at": "2026-12-15T19:00:00Z", "lift_max": 5,
    "share_max": 8,
    "reward": {
      "contents": [
        { "type": "currency", "amount": 150 },
        { "type": "item", "item": "minecraft:orange_glazed_terracotta", "count": 32 }
      ],
      "path_xp": 100
    }
  },
  "next_opening_at": "2026-12-21T17:00:00Z"
}
```

| Field | Notes |
|---|---|
| `contract` | `null` when none is running: count nothing |
| `icon`, `task` | What to draw, and the sentence for one crate |
| `status` | `open`, or `completed`: the goal is lifted and a first crate is still welcome until the next contract |
| `next_lift_at` | `null` once completed |
| `share_max` | Crates one player may count for. `null` once completed |
| `players` | A count. Names are never public |

## `POST /api/contracts/deliveries`

At most 100 deliveries a call, applied in order.

```json
{
  "deliveries": [
    {
      "id": "3f0c1a52-6a0e-4c0e-9b7e-0d3c5f0a9a11",
      "contract_id": 12,
      "player_uuid": "069a79f444e94726a5befca90e38aaf5",
      "crates": 8,
      "occurred_at": 1797359400000
    }
  ]
}
```

| Field | Rule |
|---|---|
| `id` | A UUID made when the crate is finished. The same one on every retry, and only once per call |
| `contract_id` | The contract the events counted for |
| `player_uuid` | 32 lowercase hex characters, no dashes |
| `crates` | 1 to 256 |
| `occurred_at` | Epoch **milliseconds** of the delivery, not of the call. A time in the future is read as now |

Answer `200`, one result per delivery in the same order, then the same body as `GET /api/contracts/current`:

```json
{
  "results": [
    { "id": "3f0c1a52-…", "replayed": false, "accepted": 5, "returned": 3, "reason": "share_limit", "player_crates": 8 }
  ],
  "contract": { "…": "…" },
  "next_opening_at": "…"
}
```

`accepted + returned` is always `crates`. `returned` crates do not count and nothing is owed for
them. `player_crates` is the player's total in that contract.

| `reason` | Meaning |
|---|---|
| `null` | Everything counts |
| `share_limit` | The player reached `share_max` |
| `goal_covered` | Enough crates are in |
| `contract_closed` | The next contract had opened. A first crate brought before that still counts and is paid, if it arrives within 14 days |
| `unknown_player` | The website has no such player: call `player/ensure-exists`, then send a **new** delivery |
| `unknown_contract` | Refresh the current contract |

## Outbox

1. When a crate is finished: write the delivery to the world save with a new `id`, in the same save as the counter.
2. Send from another thread, with a 5 second timeout.
3. On an answer: drop the delivery and tell the player what counted.

| Answer | Do |
|---|---|
| Timeout, connection error, `5xx`, `429` | Keep it and retry with the same `id`: 5 s, doubling up to 5 min. Honour `Retry-After` |
| `404` with `"code": "feature_off"` | Keep it, stop counting, check `current` every 5 minutes |
| `401`, `403` | Keep it, log an error, renew the token |
| `422` | Nothing in the call was applied. Send the deliveries one by one; log and drop the refused one |

A retry is always safe: the first answer is stored under the `id` and comes back with `"replayed": true`. A reused `id`
gets the first answer too, whatever the new content, so never reuse one.

With the website down, counting goes on from the copy. Crates sent late go up with a later lift. The website
applies evenings it missed when it is back, one lift each. Crates finished before Monday 18:00 and sent up to 48 hours
later still count for that Monday. If the goal shrank meanwhile, those above the new goal are answered `goal_covered`.

## Reward

One pending reward per player through the usual `/api/rewards/pending`, with `"source": "contract"` and a label in both
languages. The `currency` entry is already credited by the website: show it, do not apply it. **A mod version that
refuses a reward holding a `currency` entry keeps the whole reward pending**, so step 1 of the spec's build order must
cover `contract`. Path XP needs nothing from the mod.

## Admin repair

To repair a crate lost in a crash, send a normal delivery with a new `id`.
