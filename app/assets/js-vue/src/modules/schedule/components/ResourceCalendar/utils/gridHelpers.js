export const DAY_WIDTH = 40
export const RESOURCE_WIDTH = 180
export const EVENT_HEIGHT = 28

export function assignLanes(events) {
  const lanes = []
  return events.map(e => {
    if (e.eventType === 'background') return { ...e, lane: 0 }
    let lane = lanes.findIndex(laneEnd => laneEnd < e.startCol)
    if (lane === -1) { lane = lanes.length; lanes.push(-1) }
    lanes[lane] = e.endCol
    return { ...e, lane }
  })
}

function laneCountOf(events) {
  return events.reduce((max, e) => Math.max(max, e.lane + 1), 0)
}

// Pinned events take the top lanes and are never hidden; past `maxLanes` further lanes the rest
// is collapsed into a "+N" per day (overflowLane is the row the "+N" cells sit in).
// maxLanes = 0 hides every unpinned event and leaves only a per-day count (summaryOnly)
export function layoutLanes(events, { maxLanes = null, isPinned = () => false } = {}) {
  const background = events.filter(e => e.eventType === 'background').map(e => ({ ...e, lane: 0 }))
  const normal = events.filter(e => e.eventType !== 'background')

  if (maxLanes === null || maxLanes === undefined) {
    const laid = assignLanes(normal)
    return { events: [...background, ...laid], laneCount: laneCountOf(laid), overflow: [], overflowLane: null, summaryOnly: false }
  }

  const pinned = assignLanes(normal.filter(e => isPinned(e)))
  const pinnedLanes = laneCountOf(pinned)
  const rest = assignLanes(normal.filter(e => !isPinned(e))).map(e => ({ ...e, lane: e.lane + pinnedLanes }))
  const limit = pinnedLanes + maxLanes
  const visible = rest.filter(e => e.lane < limit)
  const hidden = rest.filter(e => e.lane >= limit)

  const hiddenByCol = new Map()
  hidden.forEach(e => {
    for (let col = e.startCol; col <= e.endCol; col++) {
      hiddenByCol.set(col, (hiddenByCol.get(col) || 0) + 1)
    }
  })
  const overflow = [...hiddenByCol.keys()].sort((a, b) => a - b).map(col => ({
    col,
    hiddenCount: hiddenByCol.get(col),
    totalCount: rest.filter(e => e.startCol <= col && e.endCol >= col).length,
    events: rest.filter(e => e.startCol <= col && e.endCol >= col).sort((a, b) => a.lane - b.lane)
  }))

  const shown = [...pinned, ...visible]
  return {
    events: [...background, ...shown],
    laneCount: laneCountOf(shown) + (overflow.length ? 1 : 0),
    overflow,
    overflowLane: overflow.length ? limit : null,
    summaryOnly: maxLanes === 0
  }
}

export function eventPositionStyle(event) {
  return {
    left: RESOURCE_WIDTH + event.startCol * DAY_WIDTH + 'px',
    width: Math.max(1, event.endCol - event.startCol + 1) * DAY_WIDTH - 2 + 'px',
    top: event.lane * EVENT_HEIGHT + 2 + 'px'
  }
}

// Keyed by production task status (ProductionTaskStatus)
export const STATUS_COLORS = {
  awaits:         { bg: '#fff3cd', border: '#ffc107', text: '#856404' },
  started:        { bg: '#ffe5d0', border: '#fd7e14', text: '#7a3d00' },
  in_progress:    { bg: '#cff4fc', border: '#0dcaf0', text: '#055160' },
  completed:      { bg: '#d1e7dd', border: '#198754', text: '#0a3622' },
  not_applicable: { bg: '#e2e3e5', border: '#6c757d', text: '#41464b' },
  // Order envelope bar (orders calendar) - uses the app primary colour, distinct from task statuses above
  order_range:    { bg: 'var(--colorPrimary)', border: 'var(--colorPrimary)', text: '#ffffff' },
  // Bar being planned in the start-production drawer, not saved yet
  planned:        { bg: 'var(--colorPrimary)', border: 'var(--colorPrimary)', text: '#ffffff' }
}

export function eventColors(event) {
  const status = STATUS_COLORS[event.orderStatus] || STATUS_COLORS.awaits
  return {
    background: event.color || status.bg,
    borderColor: status.border,
    color: status.text
  }
}
