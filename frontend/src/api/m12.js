import { http } from '../utils/request';

export const supplierAssessApi = {
  list: (params = {}) => http.get('/api/supplierAssess/list', params),
  save: (data) => http.post('/api/supplierAssess/save', data)
};

export const supplierImproveApi = {
  list: (params = {}) => http.get('/api/supplierImprove/list', params),
  verify: (data) => http.post('/api/supplierImprove/verify', data)
};
