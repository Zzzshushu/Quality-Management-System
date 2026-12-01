import { http } from '../utils/request';

export const labSampleApi = {
  list: (params = {}) => http.get('/api/lab/sample/list', params),
  create: (data) => http.post('/api/lab/sample/create', data),
  admit: (data) => http.post('/api/lab/sample/admit', data)
};

export const labTaskApi = {
  list: (params = {}) => http.get('/api/lab/task/list', params),
  create: (data) => http.post('/api/lab/task/create', data),
  finish: (data) => http.post('/api/lab/task/finish', data)
};

export const equipmentApi = {
  list: (params = {}) => http.get('/api/equipment/list', params),
  calibrate: (data) => http.post('/api/equipment/calibrate', data)
};
