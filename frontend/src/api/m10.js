import { http } from '../utils/request';

export const documentApi = {
  list: (params = {}) => http.get('/api/document/list', params),
  save: (data) => http.post('/api/document/save', data)
};

export const auditApi = {
  list: (params = {}) => http.get('/api/audit/list', params),
  save: (data) => http.post('/api/audit/save', data)
};
