import {
    canApplyTransition,
    TRANSITION_RESTORE,
    TRANSITION_START_PRODUCTION,
    TRANSITION_TO_ARCHIVE,
    TRANSITION_TO_WAREHOUSE,
} from '@/modules/agreement/statusTransitions'
import { User } from '@/services/privilages'

function user(grants, roles = ['ROLE_USER']) {
    const u = new User({ roles })
    u.setGrants(grants)
    return u
}

const completedLine = { availableStatusTransitions: [TRANSITION_TO_WAREHOUSE, TRANSITION_TO_ARCHIVE, 'to_trash'] }

describe('canApplyTransition', () => {
    it('needs both the transition on the line and the grant', () => {
        const u = user(['order.status:warehouse'])

        expect(canApplyTransition(u, completedLine, TRANSITION_TO_WAREHOUSE)).toBe(true)
        expect(canApplyTransition(u, completedLine, TRANSITION_TO_ARCHIVE)).toBe(false)
        expect(canApplyTransition(u, completedLine, TRANSITION_RESTORE)).toBe(false)
    })

    it('ignores a grant when the line does not permit the transition', () => {
        const u = user(['order.status:restore', 'production.start'])

        expect(canApplyTransition(u, completedLine, TRANSITION_RESTORE)).toBe(false)
        expect(canApplyTransition(u, completedLine, TRANSITION_START_PRODUCTION)).toBe(false)
    })

    it('offers nothing for a line without the field', () => {
        const u = user(['authorization.admin'])

        expect(canApplyTransition(u, {}, TRANSITION_TO_WAREHOUSE)).toBe(false)
        expect(canApplyTransition(u, null, TRANSITION_TO_WAREHOUSE)).toBe(false)
    })

    it('does not let ROLE_ADMIN through without the grant, as the endpoint would refuse', () => {
        const u = user([], ['ROLE_ADMIN'])

        expect(canApplyTransition(u, completedLine, TRANSITION_TO_WAREHOUSE)).toBe(false)
    })
})
