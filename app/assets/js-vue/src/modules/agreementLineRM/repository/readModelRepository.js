import axios from 'axios';

export function rmSearch(search) {
    return axios.post('/agreement-line/rm/search', { search });
}