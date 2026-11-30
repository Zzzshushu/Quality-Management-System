import { http } from '../utils/request';

export const standardApi = {
  inspectionItems: (params = {}) => http.get('/api/inspectionItem/list', params),
  samplingPlans: (params = {}) => http.get('/api/samplingPlan/list', params),
  standards: (params = {}) => http.get('/api/standard/list', params),
  detail: (id) => http.get('/api/standard/detail', { id }),
  save: (data) => http.post('/api/standard/save', data),
  publish: (data) => http.post('/api/standard/publish', data)
};
