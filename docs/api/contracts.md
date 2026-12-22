# Orbital contract API (for the mod)

Website half of the weekly contract, spec 033 section 2. Off by default: `ORBITAL_CONTRACT_ENABLED=true` turns it on.
Code: `app/Contracts`, numbers in `config/contracts.php`, goods in `resources/contracts/catalogue.json`.

## Who does what

| Website | Mod |
|---|---|
| Picks the contract, sets the goal from playtime, lifts the hold, pays | Shows the contract, takes the items at the dock, sends deliveries |
| Decides how many crates count | Gives the other crates back |

This differs from the spec's `PUT /api/contracts/{id}`: the mod does not own the state. It keeps a copy to show and an
outbox of deliveries. No milestone, stage or Elevator storage is involved on either side.

## Rules

| Rule | Value |
|---|---|
| Crate | `crate_size` units of `item`, never a part of a crate |
| Goal | 5 crates per player with 30 minutes in the last 7 days, for 3 players at least and 40 at most |
| Opening | Monday 18:00 Europe/Paris, once the goal is covered. Otherwise the contract stays open; its goal may shrink, never grow |
| Lift | Every day at 20:00 Europe/Paris, at most a third of the goal, rounded up |
| Share | `share_max` crates per player until `share_until`, then no limit |
| Goal covered | Only a player with no crate in may bring one, and one only |
| Reward | One crate earns all of it. Paid when the goal is lifted, or at once for a later first crate |

## Authentication and limits

`POST` needs `Authorization: Bearer <token>` of a service account with `reward_service`, which the Minecraft account
holds. The limit is the service one: 1200 requests a minute (`RATE_LIMIT_API_SERVICE`). `GET` is public; send the token
anyway, or the server shares the 60 a minute of its IP.

## `GET /api/contracts/current`

Poll once a minute, never on the server thread. Times are UTC.

```json
{
  "contract": {
    "id": 12, "key": "crew_bread", "status": "open",
    "item": "minecraft:bread", "crate_size": 16,
    "name": { "en": "Bread for the orbital crew", "fr": "Du pain pour l'équipage" },
    "brief": { "en": "…", "fr": "…" },
    "goal": 15, "delivered": 8, "lifted": 5, "hold": 3, "goal_covered": false, "players": 3,
    "opened_at": "2026-12-14T17:00:00Z", "completed_at": null,
    "next_lift_at": "2026-12-15T19:00:00Z", "lift_max": 5,
    "share_max": 5, "share_until": "2026-12-17T19:00:00Z",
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
| `contract` | `null` when none is running. The dock is then closed |
| `status` | `open`, or `completed`: the goal is lifted and a first crate is still welcome until the next contract |
| `next_lift_at` | `null` once completed |
| `share_max` | `null` once the limit is over |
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
| `id` | A UUID made when the items leave the inventory. The same one on every retry, and only once per call |
| `contract_id` | The contract shown at the dock at that moment |
| `player_uuid` | 32 lowercase hex characters, no dashes |
| `crates` | 1 to 256 |
| `occurred_at` | Epoch **milliseconds** of the delivery, not of the call. A time in the future is read as now |

Answer `200`, one result per delivery in the same order, then the same body as `GET /api/contracts/current`:

```json
{
  "results": [
    { "id": "3f0c1a52-…", "replayed": false, "accepted": 5, "returned": 3, "reason": "share_limit", "player_crates": 5 }
  ],
  "contract": { "…": "…" },
  "next_opening_at": "…"
}
```

`accepted + returned` is always `crates`. Give `returned` crates back to the player. `player_crates` is the player's
total in that contract.

| `reason` | Meaning |
|---|---|
| `null` | Everything counts |
| `share_limit` | The player reached `share_max` |
| `goal_covered` | Enough crates are in |
| `contract_closed` | The next contract had opened. A first crate brought before that still counts and is paid, if it arrives within 14 days |
| `unknown_player` | The website has no such player: call `player/ensure-exists`, then send a **new** delivery |
| `unknown_contract` | Refresh the current contract |

## Outbox

1. At the dock: check `contract`, `share_max` and `goal_covered` from the copy, take the items, write the delivery to
   the world save, then answer the player.
2. Send from another thread, with a 5 second timeout.
3. On an answer: give back the returned crates and drop the delivery **in the same save**. If the player is offline, keep
   the crates for the next login.

| Answer | Do |
|---|---|
| Timeout, connection error, `5xx`, `429` | Keep it and retry with the same `id`: 5 s, doubling up to 5 min. Honour `Retry-After` |
| `404` with `"code": "feature_off"` | Keep it, close the dock, check `current` every 5 minutes |
| `401`, `403` | Keep it, log an error, renew the token |
| `422` | Nothing in the call was applied. Send the deliveries one by one; log the refused one and return its crates |

A retry is always safe: the first answer is stored under the `id` and comes back with `"replayed": true`. A reused `id`
gets the first answer too, whatever the new content, so never reuse one.

With the website down, players keep delivering from the copy. Crates sent late go up with a later lift. The website
applies evenings it missed when it is back, one lift each. Crates brought before Monday 18:00 and sent up to 48 hours
later still count for that Monday. If the goal shrank meanwhile, those above the new goal come back as `goal_covered`.

## Reward

One pending reward per player through the usual `/api/rewards/pending`, with `"source": "contract"` and a label in both
languages. The `currency` entry is already credited by the website: show it, do not apply it. **A mod version that
refuses a reward holding a `currency` entry keeps the whole reward pending**, so step 1 of the spec's build order must
cover `contract`. Path XP needs nothing from the mod.

## Admin repair

To give back a delivery lost in a crash, send a normal delivery with a new `id`.
