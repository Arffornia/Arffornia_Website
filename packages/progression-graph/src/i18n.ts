import type { Locale, Text } from './types.ts';

const STRINGS = {
  en: {
    title: 'Progression',
    stage: 'Stage :n',
    milestones: ':done / :total milestones',
    threshold_left: ':left more milestones for the :pct % threshold, then deliver the module to open stage :next',
    threshold_left_one: '1 more milestone for the :pct % threshold, then deliver the module to open stage :next',
    threshold_met: ':pct % threshold reached: deliver the module to open stage :next',
    left: ':left more to reach the threshold',
    left_deliver: ':left more, then deliver the module',
    ready: 'Threshold reached',
    ready_deliver: 'Threshold reached: deliver the module',
    stage_last: 'Last stage',
    stage_all_done: 'Every milestone is done',
    module: 'Module',
    module_for: 'Module for stage :next',
    module_later: 'Coming later',
    mods: 'Mods',
    mods_label: 'Filter by mod',
    mods_hint: 'Pick one or more mods to show only them.',
    module_empty: 'No module defined for this stage yet',
    module_hint: 'Delivered to the Space Elevator with the stage threshold reached, it opens stage :next',
    module_hint_last: 'To deliver to the Space Elevator',
    catalog: 'All milestones, without a player',
    all: 'All',
    tags_label: 'Filter mods by tag',
    done: 'Done',
    available: 'Available',
    locked: 'Locked',
    incoming: 'Needed before it (upstream)',
    outgoing: 'Opened by it (downstream)',
    backward: 'Requirement placed at a later stage: data error, shown on hover',
    backward_tip: 'Requires “:title” from stage :from, later than this milestone (stage :to): data error in the tree',
    data_errors: 'Data errors',
    search_button: 'Search',
    palette_placeholder: 'Search a milestone, an item, a mod or a stage',
    search_short: 'Milestone, item, mod',
    palette_empty: 'No result',
    palette_keys: '↑ ↓ to move · Enter to open · Esc to close',
    kind_milestone: 'Milestone',
    kind_item: 'Item',
    kind_graph: 'Mod',
    kind_stage: 'Stage',
    item_in: 'in :title',
    graph_only: 'show only this mod',
    path: 'Path from your progress',
    path_left_one: '1 milestone to do before this one',
    path_left: ':n milestones to do before this one',
    path_more: '+ :n more',
    path_ready: 'Nothing left before it',
    zoom_in: 'Zoom in',
    zoom_out: 'Zoom out',
    fit: 'Fit to screen',
    center_target: 'Centre on the targeted milestone (T)',
    beacon_go: 'Show :title, off screen',
    beacon_tutorial: 'Tutorial',
    beacon_target: 'Target',
    theme_dark: 'Switch to dark theme',
    theme_light: 'Switch to light theme',
    close: 'Close',
    stage_of: 'Stage :n',
    validate_deliver: 'Deliver to the Space Elevator',
    validate_none: 'Nothing to deliver yet',
    unlocks: 'Unlocks',
    requires: 'Requires',
    leads_to: 'Leads to',
    other_graph: 'other tree: :graph',
    gate_machine: 'machine recipe',
    gate_ingredient: 'Arffornia ingredient',
    gate_crafting: 'locked until this milestone',
    nothing: 'Nothing',
  },
  fr: {
    title: 'Progression',
    stage: 'Étape :n',
    milestones: ':done / :total jalons',
    threshold_left: 'Encore :left jalons pour le seuil de :pct %, puis livre le module pour ouvrir l’étape :next',
    threshold_left_one: 'Encore 1 jalon pour le seuil de :pct %, puis livre le module pour ouvrir l’étape :next',
    threshold_met: 'Seuil de :pct % atteint : livre le module pour ouvrir l’étape :next',
    left: 'Encore :left pour atteindre le seuil',
    left_deliver: 'Encore :left, puis livre le module',
    ready: 'Seuil atteint',
    ready_deliver: 'Seuil atteint : livre le module',
    stage_last: 'Dernière étape',
    stage_all_done: 'Tous les jalons sont faits',
    module: 'Module',
    module_for: 'Module pour l’étape :next',
    module_later: 'Bientôt',
    mods: 'Mods',
    mods_label: 'Filtrer par mod',
    mods_hint: 'Choisis un ou plusieurs mods pour ne voir qu’eux.',
    module_empty: 'Pas encore de module pour cette étape',
    module_hint: 'Livré à l’ascenseur spatial une fois le seuil atteint, il ouvre l’étape :next',
    module_hint_last: 'À livrer à l’ascenseur spatial',
    catalog: 'Tous les jalons, sans joueur',
    all: 'Tout',
    tags_label: 'Filtrer les mods par thème',
    done: 'Fait',
    available: 'Disponible',
    locked: 'Verrouillé',
    incoming: 'Nécessaire avant (en amont)',
    outgoing: 'Ouvert ensuite (en aval)',
    backward: 'Prérequis placé à une étape ultérieure : erreur de données, visible au survol',
    backward_tip: 'Demande « :title » de l’étape :from, plus tard que ce jalon (étape :to) : erreur de données dans l’arbre',
    data_errors: 'Erreurs de données',
    search_button: 'Rechercher',
    palette_placeholder: 'Chercher un jalon, un item, un mod ou une étape',
    search_short: 'Jalon, item, mod',
    palette_empty: 'Aucun résultat',
    palette_keys: '↑ ↓ pour choisir · Entrée pour ouvrir · Échap pour fermer',
    kind_milestone: 'Jalon',
    kind_item: 'Item',
    kind_graph: 'Mod',
    kind_stage: 'Étape',
    item_in: 'dans :title',
    graph_only: 'n’afficher que ce mod',
    path: 'Chemin depuis ta progression',
    path_left_one: '1 jalon à faire avant celui-ci',
    path_left: ':n jalons à faire avant celui-ci',
    path_more: '+ :n autres',
    path_ready: 'Plus rien à faire avant',
    zoom_in: 'Zoomer',
    zoom_out: 'Dézoomer',
    fit: 'Tout afficher',
    center_target: 'Centrer sur le jalon ciblé (T)',
    beacon_go: 'Afficher :title, hors de l’écran',
    beacon_tutorial: 'Tutoriel',
    beacon_target: 'Cible',
    theme_dark: 'Passer au thème sombre',
    theme_light: 'Passer au thème clair',
    close: 'Fermer',
    stage_of: 'Étape :n',
    validate_deliver: 'À livrer à l’ascenseur spatial',
    validate_none: 'Rien à livrer pour le moment',
    unlocks: 'Débloque',
    requires: 'Prérequis',
    leads_to: 'Mène à',
    other_graph: 'autre arbre : :graph',
    gate_machine: 'recette machine',
    gate_ingredient: 'ingrédient Arffornia',
    gate_crafting: 'verrouillé jusqu’à ce jalon',
    nothing: 'Rien',
  },
} as const;

const TAGS = {
  en: {
    tech: 'Tech', magic: 'Magic', farming: 'Farming', food: 'Food', storage: 'Storage', logistics: 'Logistics',
    power: 'Power', processing: 'Processing', automation: 'Automation', tools: 'Tools', mobility: 'Mobility',
    combat: 'Combat', building: 'Building', exploration: 'Exploration', decoration: 'Decoration',
  },
  fr: {
    tech: 'Tech', magic: 'Magie', farming: 'Agriculture', food: 'Nourriture', storage: 'Stockage', logistics: 'Logistique',
    power: 'Énergie', processing: 'Traitement', automation: 'Automatisation', tools: 'Outils', mobility: 'Mobilité',
    combat: 'Combat', building: 'Construction', exploration: 'Exploration', decoration: 'Décoration',
  },
} as const satisfies Record<Locale, Record<string, string>>;

export type MessageKey = keyof (typeof STRINGS)['en'];

export function translator(locale: Locale) {
  const table = STRINGS[locale] ?? STRINGS.en;
  const fmt = new Intl.NumberFormat(locale === 'fr' ? 'fr-FR' : 'en-US');
  return {
    t(key: MessageKey, params: Record<string, string | number> = {}): string {
      return table[key].replace(/:([a-z]+)/g, (all, name: string) =>
        name in params ? (typeof params[name] === 'number' ? fmt.format(params[name] as number) : String(params[name])) : all,
      );
    },
    text(value: Text | undefined): string {
      if (!value) return '';
      return (locale === 'fr' && value.fr) || value.en;
    },
    graph(graph: { key: string; name: Text } | undefined): string {
      if (!graph) return '';
      return locale === 'fr' && !graph.name.fr && graph.key === 'tutorial' ? table.beacon_tutorial : this.text(graph.name);
    },
    tag(tag: string): string {
      const names: Record<string, string> = TAGS[locale] ?? TAGS.en;
      return names[tag] ?? tag.charAt(0).toUpperCase() + tag.slice(1).replace(/_/g, ' ');
    },
    number: (n: number) => fmt.format(n),
    /** 24 950 -> "24k": cut, never rounded up, so an unfinished delivery does not read as complete. */
    shortNumber(n: number): string {
      if (n < 1000) return fmt.format(n);
      const [unit, suffix] = n < 1_000_000 ? [1000, 'k'] : [1_000_000, 'M'];
      return fmt.format(n < 10 * unit ? Math.floor((n * 10) / unit) / 10 : Math.floor(n / unit)) + suffix;
    },
  };
}

export type Translator = ReturnType<typeof translator>;
