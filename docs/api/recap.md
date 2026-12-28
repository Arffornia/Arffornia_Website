# Login recap API (for the mod)

"While you were away", spec 033 section 4. Off by default: `LOGIN_RECAP_ENABLED=true` turns it on. Code: `app/Recap/Recap.php`.

## `GET /api/players/{uuid}/recap?since=<epoch ms>&locale=<en|fr>`

`uuid` has no dashes. Bearer token of the game server (`reward_service`), of the player, or of an admin.

| Parameter | Rule |
|---|---|
| `since` | End of the player's last session, epoch milliseconds. Send it: without it the website uses the last playtime report, which the current session may already have moved |
| `locale` | The player's language. Default `en` |

```json
{
  "shown": true,
  "since": "2026-12-10T12:00:00Z",
  "facts": [
    { "type": "team_milestones", "text": "Your team completed “Water power”. Thanks to Tom.", "data": { "milestones": ["main/water_power"], "players": ["Tom"] } },
    { "type": "next_step", "text": "Next for your team: “Copper age”.", "data": { "milestone": "main/copper_age" } }
  ]
}
```

`shown` is `false`, with no facts, for a first visit or an absence under 12 hours. An absence over 60 days tells the last 60.

An unknown player answers `404`, a `since` that is not epoch milliseconds between 2020 and 2100 answers `422`.

## Facts

At most one of each, so at most five, always in this order:

| `type` | `data` | Says |
|---|---|---|
| `team_milestones` | `milestones`, `players` | What teammates completed, newest first |
| `team_stage` | `stage` | The highest stage the team opened |
| `other_stages` | `teams`: `name`, `stage` | Up to three others, then a count. Solo players at the same stage are one line |
| `contract` | `contract_id`, `status`, `player_crates` | The weekly contract ([contracts.md](contracts.md)), when that feature is on. A share is one crate of that API |
| `next_step` | `milestone` | The team's target when it can be done now, else the first available milestone |

## Privacy

Apply nothing yourself: the answer is already filtered.

| Setting | Effect |
|---|---|
| "Show when I'm online" off | Teammates read the milestone without the name |
| "Appear in rankings" off | A solo player is left out. A team is left out when every member did it, and loses its name when it is named after such a member or founder |
| Private progression | Left out for everyone outside the team |

A solo player is never named. Team names come from players: show `text` as plain text, never as chat markup.

## When the website does not answer

Ask once at login, off the server thread, with a 3 second timeout. On any error, a `404` or a late answer, show nothing
and do not retry: the recap is a courtesy.
