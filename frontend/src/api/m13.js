import { http } from '../utils/request';

export const qualityStatApi = {
  yield: (params = {}) => http.get('/api/stat/yield', params),
  defect: (params = {}) => http.get('/api/stat/defect', params),
  trend: (params = {}) => http.get('/api/stat/trend', params),
  dashboard: (params = {}) => http.get('/api/stat/dashboard', params)
};

export const kpiApi = {
  list: (params = {}) => http.get('/api/kpi/list', params)
};
