/** What the player asked for with a milestone's button: target it, or clear the goal (`milestone` null). */
export interface TargetRequest {
  key: string;
  milestone: string | null;
}

export type TargetNote = 'target_pending_next' | 'target_set_next' | 'target_refused';

export interface TargetSituation {
  pending: TargetRequest | null;
  answered: (TargetRequest & { accepted: boolean }) | null;
  /** The goal the last refresh read. */
  target: string | null;
  inTour: boolean;
  /** Whether the button answers a click. */
  enabled: boolean;
}

/**
 * The line under a milestone's button that says what to do next. The game reports a refusal after 15 s even when the
 * change lands later, so what the refresh read wins over that answer: clicking again would undo it.
 */
export function targetNote(key: string, { pending, answered, target, inTour, enabled }: TargetSituation): TargetNote | null {
  if (pending?.key === key) return pending.milestone === null ? null : 'target_pending_next';
  if (answered?.key !== key) return null;
  const landed = answered.milestone === null ? target !== key : target === key;
  if (!enabled) return null;
  if (landed) return answered.milestone === null || inTour ? null : 'target_set_next';
  return !answered.accepted ? 'target_refused' : null;
}
