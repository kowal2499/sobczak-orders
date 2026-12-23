import axios from "axios";

export function changeAgreementLineStatus(agreementLineId, transition) {
    return axios.post(`/agreement-line/${agreementLineId}/status`, { transition });
}
