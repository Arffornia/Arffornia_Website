import type { ItemCount, PlayerState, Snapshot } from '../../packages/progression-graph/src/index.ts';

/**
 * What the game answers to `{type: 'tour'}` while the player is in a tutorial plot (spec 023 D2): the plot has its own
 * progression and quantities, which the website knows nothing about.
 */
export interface Tour {
  target: string | null;
  delivered: string[];
  goals: { key: string; deliver: ItemCount[]; unlocks: string[] }[];
  /** The game's own names of the items above, in the player's language. */
  names?: Record<string, string>;
}

/** The tour's goals are open there, whatever the team has done or not in its world. */
export function tourState(tour: Tour, snapshot: Snapshot): PlayerState {
  const stages = snapshot.milestones.filter((m) => tour.goals.some((goal) => goal.key === m.key)).map((m) => m.stage);
  return { done: tour.delivered, open_stage: Math.max(1, ...stages), only: tour.goals.map((goal) => goal.key), deliveries: [] };
}

/** The model with the tour's quantities on its goals, so the card asks for what the plot's Space Elevator asks for. */
export function withTourGoals<T extends Snapshot>(snapshot: T, tour: Tour): T {
  const goals = new Map(tour.goals.map((goal) => [goal.key, goal]));
  return {
    ...snapshot,
    milestones: snapshot.milestones.map((milestone) => {
      const goal = goals.get(milestone.key);
      if (!goal) return milestone;
      return {
        ...milestone,
        // It describes the team's version of the goal, whose unlocks are not the plot's.
        description: undefined,
        requires: [],
        validation: { type: 'deliver' as const, items: goal.deliver },
        unlocks: goal.unlocks.map((item) => ({ item, gate_mode: 'crafting' as const })),
      };
    }),
  };
}
