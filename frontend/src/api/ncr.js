import { http } from '../utils/request';

export const ncrApi = {
  list: (params = {}) => http.get('/api/ncr/list', params),
  submitMrb: (data) => http.post('/api/ncr/mrb', data),
  dispose: (data) => http.post('/api/ncr/dispose', data)
};
