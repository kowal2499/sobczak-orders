import { assignLanes, layoutLanes, eventPositionStyle, eventColors } from '@/modules/schedule/components/ResourceCalendar/utils/gridHelpers'

describe('assignLanes', () => {
    it('puts overlapping events on separate lanes and reuses a freed lane', () => {
        const events = [{ startCol: 0, endCol: 3 }, { startCol: 2, endCol: 4 }, { startCol: 4, endCol: 5 }]

        expect(assignLanes(events).map(e => e.lane)).toEqual([0, 1, 0])
    })

    it('keeps background events out of the lanes taken by bars', () => {
        const events = [
            { startCol: 3, endCol: 3, eventType: 'background' },
            { startCol: 3, endCol: 6 },
            { startCol: 4, endCol: 4, eventType: 'background' },
        ]

        expect(assignLanes(events).map(e => e.lane)).toEqual([0, 0, 0])
    })
})

describe('layoutLanes', () => {
    const stack = (count, startCol = 0, endCol = 0) =>
        Array.from({ length: count }, (_, i) => ({ id: `e${i}`, startCol, endCol }))

    it('shows every lane when no limit is set', () => {
        const layout = layoutLanes(stack(5))

        expect(layout.events).toHaveLength(5)
        expect(layout.laneCount).toBe(5)
        expect(layout.overflow).toEqual([])
    })

    it('hides lanes past the limit and counts them per day', () => {
        const layout = layoutLanes([...stack(4, 0, 0), { id: 'long', startCol: 0, endCol: 2 }], { maxLanes: 3 })

        expect(layout.events.map(e => e.id)).toEqual(['e0', 'e1', 'e2'])
        expect(layout.overflow.map(c => [c.col, c.hiddenCount])).toEqual([[0, 2], [1, 1], [2, 1]])
        expect(layout.overflowLane).toBe(3)
        expect(layout.laneCount).toBe(4)
    })

    it('lists every event of the day in the popover, not only the hidden ones', () => {
        const layout = layoutLanes(stack(4), { maxLanes: 2 })

        expect(layout.overflow[0].events.map(e => e.id)).toEqual(['e0', 'e1', 'e2', 'e3'])
    })

    it('keeps pinned events on top lanes, never hidden and out of the popover', () => {
        const events = [...stack(4, 0, 1), { id: 'plan', startCol: 1, endCol: 3, pinned: true }]
        const layout = layoutLanes(events, { maxLanes: 1, isPinned: e => !!e.pinned })

        const plan = layout.events.find(e => e.id === 'plan')
        expect(plan.lane).toBe(0)
        expect(layout.events.map(e => e.id)).toEqual(['plan', 'e0'])
        expect(layout.overflow.flatMap(c => c.events.map(e => e.id))).not.toContain('plan')
        expect(layout.overflowLane).toBe(2)
    })

    it('with zero lanes shows only pinned events and counts every task of the day', () => {
        const events = [...stack(3, 0, 1), { id: 'short', startCol: 1, endCol: 1 }, { id: 'plan', startCol: 0, endCol: 2, pinned: true }]
        const layout = layoutLanes(events, { maxLanes: 0, isPinned: e => !!e.pinned })

        expect(layout.summaryOnly).toBe(true)
        expect(layout.events.map(e => e.id)).toEqual(['plan'])
        expect(layout.overflow.map(c => [c.col, c.totalCount])).toEqual([[0, 3], [1, 4]])
        expect(layout.overflowLane).toBe(1)
        expect(layout.laneCount).toBe(2)
    })

    it('leaves background events visible and outside the count', () => {
        const layout = layoutLanes([{ id: 'bg', startCol: 0, endCol: 0, eventType: 'background' }, ...stack(2)], { maxLanes: 1 })

        expect(layout.events.map(e => e.id)).toEqual(['bg', 'e0'])
        expect(layout.overflow).toEqual([expect.objectContaining({ col: 0, hiddenCount: 1 })])
    })
})

describe('eventPositionStyle', () => {
    it('positions by column index and lane', () => {
        expect(eventPositionStyle({ startCol: 2, endCol: 4, lane: 1 })).toEqual({ left: '260px', width: '118px', top: '30px' })
    })
})

describe('eventColors', () => {
    it('renders a planned bar in the primary colour with white text', () => {
        expect(eventColors({ orderStatus: 'planned' })).toEqual({
            background: 'var(--colorPrimary)',
            borderColor: 'var(--colorPrimary)',
            color: '#ffffff',
        })
    })
})
