/**
 * Applies the answer of a list query narrowed to one line: the row is replaced in place, or
 * removed when the line no longer matches the list's criteria. A line not on the page is ignored.
 */
export function applyRefreshedRow(rows, lineId, freshRows, idOf) {
    const index = rows.findIndex(row => idOf(row) === lineId)
    if (index === -1) {
        return { rows, removed: false }
    }

    const fresh = freshRows.find(row => idOf(row) === lineId)
    if (!fresh) {
        return { rows: rows.filter((_, i) => i !== index), removed: true }
    }

    return { rows: rows.map((row, i) => (i === index ? fresh : row)), removed: false }
}
