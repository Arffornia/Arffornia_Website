---
paths:
  - "resources/news/**"
  - "resources/mods.json"
  - "resources/item-names/**"
  - "resources/wiki/**"
  - "scripts/**"
  - "public/images/**"
  - "app/Repositories/**"
  - "app/Console/Commands/**"
  - "app/Services/**"
  - "app/Http/Controllers/**"
  - "sync_textures.sh"
---

# Content snapshots: icons, item names, news, mods list, profile

- Mojang's `/user/profiles/{uuid}/names` endpoint no longer exists; the `checkNewPlayer` route that used it was removed (no consumer). Players are created at Microsoft login or on
  their first server join, by `UserRepository::createUser` only. `users.uuid` is unique (32 lowercase hex digits, no
  dashes; service accounts have their own table), so the second of two parallel creations gets the existing account.
  `php artisan users:list-duplicates` (read-only) finds what would stop the migration that adds the index.
- Item icons by registry id are not in this repo: `/icons/{size}/{ns}/{path}.png` and `/icons/manifest.json` come from
  the `item-icons` Garage bucket (contract and refresh in `scripts/icons/README.md`). `public/images/item_textures/`
  (display-name files, `sync_textures.sh`) is the old export still read through milestone `image_path`; drop it once
  nothing reads `image_path`.
- Item display names (`WikiRepository::itemName`, used by the guide and the profile): the guide's `resources/wiki/lang`
  (Arffornia items), then `resources/item-names/{en,fr}.json`, generated from the pack's Minecraft and mod lang files
  by `scripts/item-names.sh`; French falls back to English, then to the id.
- News images (`news.imgUrl`) are paths under `public/images/news/`, shipped in both images, so they survive restarts.
  The showcase posts live in `resources/news/` (`showcase.php` plus `<slug>/{en,fr}.html`); `php artisan news:seed-showcase`
  upserts them by `slug`, so fix the text there and rerun it rather than editing those posts in `/admin/news`.
- `/mods` and the home featured mods read `resources/mods.json`, a snapshot of Arffornia_Provisioning
  `config/launcher/modList.json` (the pack, for the count and the untagged list) and Arffornia/docs
  `docs/specs/017-progression-model/mod-tags.json` (tags). Refresh it with
  `php artisan mods:refresh <modList.json> <mod-tags.json>`; it keeps the hand-written name, logo
  (`public/images/mods/`) and EN/FR description of each mod and warns about tagged mods without one.
- Profile (`App\Services\ProfileService`): "last seen" and "online" come from `users.last_connexion`, which the
  playtime report of the game server (every 5 minutes while on) updates; online means seen in the last 7 minutes.
  `users.show_online` false ("show when I'm online", `PUT /profile/online`) hides both from everyone but the
  player and admins. Heatmap, next milestones and recent events follow the progression's public/private switch.
  `GET /api/profile/{name}/overview` (`ProfileService::overview`) is the same page as JSON for the launcher's profile,
  filtered for the Sanctum bearer or a guest; change both together.
