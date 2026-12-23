import { applyRefreshedRow } from '@/modules/agreement/listRowRefresh'

const idOf = row => row.agreementLineId

const rows = [
    { agreementLineId: 1, status: 10 },
    { agreementLineId: 2, status: 10 },
    { agreementLineId: 3, status: 10 },
]

describe('applyRefreshedRow', () => {
    it('replaces the row in place when the line still matches the list', () => {
        const fresh = { agreementLineId: 2, status: 15 }

        const result = applyRefreshedRow(rows, 2, [fresh], idOf)

        expect(result.rows).toEqual([rows[0], fresh, rows[2]])
        expect(result.removed).toBe(false)
    })

    it('keeps the position even if the fresh row would sort elsewhere', () => {
        const fresh = { agreementLineId: 1, status: 20 }

        const result = applyRefreshedRow(rows, 1, [fresh], idOf)

        expect(result.rows.map(idOf)).toEqual([1, 2, 3])
    })

    it('removes the row when the line no longer matches the list', () => {
        const result = applyRefreshedRow(rows, 2, [], idOf)

        expect(result.rows.map(idOf)).toEqual([1, 3])
        expect(result.removed).toBe(true)
    })

    it('leaves the list untouched when the line is not on the page', () => {
        const result = applyRefreshedRow(rows, 99, [{ agreementLineId: 99 }], idOf)

        expect(result.rows).toBe(rows)
        expect(result.removed).toBe(false)
    })

    it('does not mutate the given rows', () => {
        const copy = [...rows]

        applyRefreshedRow(rows, 2, [], idOf)

        expect(rows).toEqual(copy)
    })
})
