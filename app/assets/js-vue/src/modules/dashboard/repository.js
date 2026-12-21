import axios from "axios";
import { dateToString, parseYMD } from "../../services/datesService";
import { fetchHistory } from "../metricHistory/repository/metricHistoryRepository";
import { STATE_WINDOW_DAYS } from "./services/trends";
import { withExpandedCapacityDays } from "../schedule/repository/capacityResponse";

/**
 * @deprecated
 */
export function getAgreementLines(start, end, departments) {
    return axios.get(`/api/reports/agreement-line-production`, {params: {start, end, departments}});
}

export function getAgreementLinesSummary(start, end) {
    return axios.get(`/reports/production/agreement-line-production-summary`, {params: {start, end}});
}

export function getProductionTasksCompletionSummary(start, end) {
    return axios.get(`/reports/production/production-tasks-completion-summary`, {params: {start, end}});
}


export function getOnTimeTolerance() {
    return axios.get('/work-configuration/on-time-tolerance');
}

/**
 * @param tolerance widełki terminowości w dniach roboczych; null = wartość obowiązująca z konfiguracji
 */
export function getProductionTasksOnTimeSummary(start, end, tolerance = null) {
    const params = tolerance === null ? {start, end} : {start, end, tolerance};
    return axios.get(`/reports/production/production-tasks-on-time-summary`, {params});
}


export function addCompletedTasksBonus(agreementLineId, payload) {
    return axios.post(`/production/factor/${agreementLineId}/completed-tasks-bonus`, payload);
}


export function getOldSummary(start, end) {
    return axios.post(`production/summary`, {
        month: (new Date(start)).getMonth() + 1,
        year: (new Date(end)).getFullYear()
    });
}

export function getProductionPendingDetails(start, end) {
    return axios.get(`/reports/production/production-pending-details`, {params: {start, end}});
}

export function getProductionFinishedDetails(start, end) {
    return axios.get(`/reports/production/production-finished-details`, {params: {start, end}});
}

export function getDepartmentsCapacity(start, end, { includeGhost = false } = {}) {
    const params = { start, end };
    if (includeGhost) {
        params.includeGhost = 1;
    }
    return axios.get(`/reports/production/production-capacity`, { params });
}

export function getWeeklyCapacity(start, end, { includeGhost = false } = {}) {
    const params = { startDate: start, endDate: end };
    if (includeGhost) {
        params.includeGhost = 1;
    }
    return withExpandedCapacityDays(axios.get(`/reports/schedule/capacity`, { params }));
}

export function getAttentionLists() {
    return axios.get(`/reports/production/attention-lists`);
}

/**
 * Historia mierników dla wykresików: wybrany miesiąc i poprzedni, bo okno stanowe (30 dni) sięga wstecz.
 */
export function getMetricHistory(start) {
    const monthStart = parseYMD(start);
    const from = new Date(monthStart.getFullYear(), monthStart.getMonth() - 1, 1);
    const to = new Date(monthStart.getFullYear(), monthStart.getMonth() + 1, 0);
    return fetchHistory(dateToString(from), dateToString(to));
}

export function getRecentMetricHistory() {
    const to = new Date();
    const from = new Date(to);
    from.setDate(to.getDate() - (STATE_WINDOW_DAYS - 1));
    return fetchHistory(dateToString(from), dateToString(to));
}
