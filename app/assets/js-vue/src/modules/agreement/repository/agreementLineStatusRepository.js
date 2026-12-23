import axios from "axios";

export function changeAgreementLineStatus(agreementLineId, transition) {
    return axios.post(`/agreement-line/${agreementLineId}/status`, { transition });
}

export function fetchAgreementLineStatus(agreementLineId) {
    return axios.get(`/agreement-line/${agreementLineId}/status`);
}
