import { panelStatusActions, statusChangeError } from '@/modules/agreement/panelStatusActions'
import {
    TRANSITION_RESTORE,
    TRANSITION_START_PRODUCTION,
    TRANSITION_TO_ARCHIVE,
    TRANSITION_TO_TRASH,
    TRANSITION_TO_WAREHOUSE,
} from '@/modules/agreement/statusTransitions'
import { User } from '@/services/privilages'

function user(grants) {
    const u = new User({ roles: ['ROLE_USER'] })
    u.setGrants(grants)
    return u
}

const ALL_GRANTS = [
    'order.status:warehouse',
    'order.status:archive',
    'order.status:trash',
    'order.status:restore',
    'production.start',
]

const completed = {
    status: 10,
    availableStatusTransitions: [TRANSITION_TO_WAREHOUSE, TRANSITION_TO_ARCHIVE, TRANSITION_TO_TRASH],
}

describe('panelStatusActions', () => {
    it('offers the transitions the line permits, in a fixed order', () => {
        const actions = panelStatusActions(user(ALL_GRANTS), completed, { dirty: false })

        expect(actions.map(a => a.transition)).toEqual([
            TRANSITION_TO_WAREHOUSE,
            TRANSITION_TO_ARCHIVE,
            TRANSITION_TO_TRASH,
        ])
    })

    it('hides a transition the user has no grant for', () => {
        const actions = panelStatusActions(user(['order.status:trash']), completed, { dirty: false })

        expect(actions.map(a => a.transition)).toEqual([TRANSITION_TO_TRASH])
    })

    it('offers restore for a trashed line', () => {
        const trashed = { status: 25, availableStatusTransitions: [TRANSITION_RESTORE] }

        const actions = panelStatusActions(user(ALL_GRANTS), trashed, { dirty: false })

        expect(actions.map(a => a.transition)).toEqual([TRANSITION_RESTORE])
    })

    it('offers production start first, as a form instead of a confirmation', () => {
        const waiting = { status: 5, availableStatusTransitions: [TRANSITION_START_PRODUCTION, TRANSITION_TO_TRASH] }

        const actions = panelStatusActions(user(ALL_GRANTS), waiting, { dirty: false })

        expect(actions.map(a => a.transition)).toEqual([TRANSITION_START_PRODUCTION, TRANSITION_TO_TRASH])
        expect(actions[0].opensForm).toBe(true)
        expect(actions[0].labelKey).toBe('startProduction')
        expect(actions[1].opensForm).toBe(false)
    })

    it('hides production start without its grant', () => {
        const waiting = { status: 5, availableStatusTransitions: [TRANSITION_START_PRODUCTION, TRANSITION_TO_TRASH] }

        const actions = panelStatusActions(user(['order.status:trash']), waiting, { dirty: false })

        expect(actions.map(a => a.transition)).toEqual([TRANSITION_TO_TRASH])
    })

    it('disables every action while the panel has unsaved changes', () => {
        const actions = panelStatusActions(user(ALL_GRANTS), completed, { dirty: true })

        expect(actions.every(a => a.disabled)).toBe(true)
    })

    it('enables actions when there is nothing to save', () => {
        const actions = panelStatusActions(user(ALL_GRANTS), completed, { dirty: false })

        expect(actions.some(a => a.disabled)).toBe(false)
    })

    it('offers nothing before the status is loaded', () => {
        expect(panelStatusActions(user(ALL_GRANTS), null, { dirty: false })).toEqual([])
    })

    it('describes each action with a label and a confirmation', () => {
        const [warehouse] = panelStatusActions(user(ALL_GRANTS), completed, { dirty: false })

        expect(warehouse.labelKey).toBe('setWarehouseStatus')
        expect(warehouse.confirmKey).toBe('setAsWarehoused')
    })
})

describe('statusChangeError', () => {
    it('shows the reason the server gave', () => {
        const error = { response: { status: 422, data: { error: 'Ta zmiana statusu nie jest dozwolona.' } } }

        expect(statusChangeError(error, 'fallback')).toBe('Ta zmiana statusu nie jest dozwolona.')
    })

    it('falls back when the server gave no reason', () => {
        expect(statusChangeError({ response: { status: 500, data: {} } }, 'fallback')).toBe('fallback')
        expect(statusChangeError(new Error('network'), 'fallback')).toBe('fallback')
    })
})
