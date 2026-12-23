// StatusTransition on the server. The line says which of them it permits
// (availableStatusTransitions), the grant says whether this user may apply it.
export const TRANSITION_START_PRODUCTION = 'start_production'
export const TRANSITION_TO_WAREHOUSE = 'to_warehouse'
export const TRANSITION_TO_ARCHIVE = 'to_archive'
export const TRANSITION_TO_TRASH = 'to_trash'
export const TRANSITION_RESTORE = 'restore'

const GRANTS = {
    [TRANSITION_START_PRODUCTION]: 'production.start',
    [TRANSITION_TO_WAREHOUSE]: 'order.status:warehouse',
    [TRANSITION_TO_ARCHIVE]: 'order.status:archive',
    [TRANSITION_TO_TRASH]: 'order.status:trash',
    [TRANSITION_RESTORE]: 'order.status:restore',
}

export function canApplyTransition(user, line, transition) {
    const available = (line && line.availableStatusTransitions) || []

    return available.includes(transition) && user.hasGrant(GRANTS[transition])
}
