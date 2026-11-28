import { http } from '../utils/request';

export const npiApi = {
  list: (params = {}) => http.get('/api/npi/list', params),
  save: (data) => http.post('/api/npi/save', data)
};
