import WorkingDaysMetric from "./components/Metrics/WorkingDaysMetric.vue";
import FactorsLimitMetric from "./components/Metrics/FactorsLimitMetric.vue";
import OrdersCountMetric from "./components/Metrics/ProductionMetric/OrdersCountMetric/index.vue";
import DepartmentsBonusMetric from "./components/Metrics/ProductionMetric/DepartmentsBonusMetric/index.vue";
import DepartmentsBonusOnTimeMetric from "./components/Metrics/ProductionMetric/DepartmentsBonusOnTimeMetric/index.vue";
import CompletionDateMetric from "./components/Metrics/CompletionDateMetric.vue";
import CapacityMetric from "./components/Metrics/ProductionMetric/CapacityMetric/index.vue";
import WeeklyCapacityMetric from "./components/Metrics/WeeklyCapacityMetric/index.vue";
import AttentionListMetric from "./components/Metrics/AttentionListMetric.vue";
import PRIVILEGES from "../../definitions/userRoles";
import { dateToString } from "../../services/datesService";
import {
    attentionTrend, departmentsBonusTrend, monthKeyOf, onTimeTrend, ordersFinishedTrend, ordersPendingTrend,
} from "./services/trends";

const GRID_COLUMNS = 12;

/**
 * Wykresik z historii mierników. Przepływy pokazują wybrany miesiąc, stany - ostatnie dni
 * do dziś albo do końca wybranego miesiąca, jeśli jest miniony.
 */
function trend(ctx, build, sourceId = "src08") {
    const source = ctx.sourcesState[sourceId];
    const series = source?.data?.series;
    if (!series || !ctx.dateRangeStart) {
        // historia jeszcze się wczytuje: kafel trzyma miejsce na wykres zamiast go potem doklejać
        return source?.isBusy ? { pending: true } : null;
    }
    const today = dateToString(new Date());
    const stateEnd = ctx.dateRangeEnd < today ? ctx.dateRangeEnd : today;

    return build(series, { monthKey: monthKeyOf(ctx.dateRangeStart), stateEnd, today });
}

/**
 * Each widget's default reading-order position (replaces the old hardcoded
 * row/col markup) and size. `grant`, when set, must be held by the current
 * user (this.$user.can(grant)) for the widget to be available at all; an
 * array means every listed grant is required.
 */
export const WIDGETS = [
    {
        key: "working_days",
        component: WorkingDaysMetric,
        order: 1,
        defaultSize: { w: 4, h: 3 },
        grant: null,
        props: ctx => ({ isBusy: ctx.sourcesState.src01.isBusy, data: ctx.sourcesState.src01.data }),
    },
    {
        key: "factors_limit",
        component: FactorsLimitMetric,
        order: 2,
        defaultSize: { w: 4, h: 3 },
        grant: null,
        props: ctx => ({ isBusy: ctx.sourcesState.src01.isBusy, data: ctx.sourcesState.src01.data }),
    },
    {
        key: "weekly_capacity",
        component: WeeklyCapacityMetric,
        order: 3,
        defaultSize: { w: 4, h: 10 },
        grant: "reports.dashboard:weekly-capacity",
        props: ctx => ({
            isBusy: ctx.sourcesState.src05.isBusy,
            data: ctx.sourcesState.src05.data,
            dateStart: ctx.dateRangeStart,
            dateEnd: ctx.dateRangeEnd,
        }),
    },
    {
        key: "orders_pending",
        component: OrdersCountMetric,
        order: 4,
        defaultSize: { w: 3, h: 3 },
        grant: PRIVILEGES.CAN_DASHBOARD_METRICS_VIEW,
        props: ctx => ({
            isBusy: ctx.sourcesState.src02.isBusy,
            data: ctx.sourcesState.src02.data,
            filters: { dateStart: ctx.dateRangeStart, dateEnd: ctx.dateRangeEnd },
            status: "orders_pending",
            class: "border-left-primary",
            trend: trend(ctx, (series, { stateEnd }) => ordersPendingTrend(series, stateEnd)),
        }),
    },
    {
        key: "orders_finished",
        component: OrdersCountMetric,
        order: 5,
        defaultSize: { w: 3, h: 3 },
        grant: PRIVILEGES.CAN_DASHBOARD_METRICS_VIEW,
        props: ctx => ({
            isBusy: ctx.sourcesState.src02.isBusy,
            data: ctx.sourcesState.src02.data,
            filters: { dateStart: ctx.dateRangeStart, dateEnd: ctx.dateRangeEnd },
            status: "orders_finished",
            class: "border-left-success",
            trend: trend(ctx, (series, { monthKey }) => ordersFinishedTrend(series, monthKey)),
        }),
    },
    {
        key: "completion_date",
        component: CompletionDateMetric,
        order: 6,
        defaultSize: { w: 2, h: 3 },
        grant: null,
        props: ctx => ({ isBusy: ctx.sourcesState.src01.isBusy, data: ctx.sourcesState.src01.data }),
    },
    {
        key: "departments_bonus",
        component: DepartmentsBonusMetric,
        order: 7,
        defaultSize: { w: 4, h: 6 },
        grant: PRIVILEGES.CAN_DASHBOARD_METRICS_VIEW,
        props: ctx => ({
            isBusy: ctx.sourcesState.src03.isBusy,
            data: ctx.sourcesState.src03.data,
            trend: trend(ctx, (series, { monthKey }) => departmentsBonusTrend(series, monthKey)),
            dateStart: ctx.dateRangeStart,
            dateEnd: ctx.dateRangeEnd,
        }),
    },
    {
        key: "departments_bonus_on_time",
        component: DepartmentsBonusOnTimeMetric,
        order: 8,
        defaultSize: { w: 4, h: 6 },
        grant: "reports.dashboard:on-time-bonus",
        props: ctx => ({
            isBusy: ctx.sourcesState.src06.isBusy,
            data: ctx.sourcesState.src06.data,
            trend: trend(ctx, (series, { monthKey }) => onTimeTrend(series, monthKey)),
            dateStart: ctx.dateRangeStart,
            dateEnd: ctx.dateRangeEnd,
            onRefresh: () => ctx.loadSources(['src06']),
            tolerance: ctx.onTimeTolerance,
            configuredTolerance: ctx.configuredOnTimeTolerance,
            onToleranceChange: days => ctx.setOnTimeTolerance(days),
        }),
    },
    {
        key: "capacity",
        component: CapacityMetric,
        order: 9,
        defaultSize: { w: 8, h: 9 },
        grant: "reports.dashboard:capacity-utilization",
        props: ctx => ({
            isBusy: ctx.sourcesState.src04.isBusy,
            data: ctx.sourcesState.src04.data,
            dateStart: ctx.dateRangeStart,
            dateEnd: ctx.dateRangeEnd,
        }),
    },
    ...[
        ["attention_overdue_orders", "overdueOrders", "attention-overdue-orders"],
        ["attention_unplanned_orders", "unplannedOrders", "attention-unplanned-orders"],
        ["attention_not_started_productions", "notStartedProductions", "attention-not-started-productions"],
        ["attention_overdue_productions", "overdueProductions", "attention-overdue-productions"],
    ].map(([key, kind, option], idx) => ({
        key,
        component: AttentionListMetric,
        order: 10 + idx,
        defaultSize: { w: 6, h: 8 },
        grant: [PRIVILEGES.CAN_PRODUCTION, `reports.dashboard:${option}`],
        props: ctx => ({
            isBusy: ctx.sourcesState.src07.isBusy,
            data: ctx.sourcesState.src07.data?.[kind] ?? null,
            kind,
            // listy pokazują stan na dziś niezależnie od wybranego miesiąca, więc historia też kończy się dziś
            trend: trend(ctx, (series, { today }) => attentionTrend(series, kind, today), "src09"),
        }),
    })),
];

export function getAvailableWidgets(canFn) {
    return WIDGETS
        .filter(widget => !widget.grant || [].concat(widget.grant).every(canFn))
        .sort((a, b) => a.order - b.order);
}

/**
 * Flows widgets shelf-style (CSS flex-wrap-like) into a fixed-column grid,
 * in the order given. Must only ever be called with an already
 * grant-filtered widget list - that way a missing grant simply shifts the
 * rest up/left instead of leaving a reserved empty cell.
 */
export function packDefaultLayout(widgets, { startY = 0 } = {}) {
    let cursorX = 0;
    let cursorY = startY;
    let rowHeight = 0;

    return widgets.map(widget => {
        const { w, h } = widget.defaultSize;

        if (cursorX + w > GRID_COLUMNS) {
            cursorX = 0;
            cursorY += rowHeight;
            rowHeight = 0;
        }

        const item = { key: widget.key, x: cursorX, y: cursorY, w, h, visible: true };

        cursorX += w;
        rowHeight = Math.max(rowHeight, h);

        return item;
    });
}
