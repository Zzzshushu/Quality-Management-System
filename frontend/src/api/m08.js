import { http } from '../utils/request';

export const complaintApi = {
  list: (params = {}) => http.get('/api/complaint/list', params),
  save: (data) => http.post('/api/complaint/save', data),
  reply: (data) => http.post('/api/complaint/reply', data)
};

export const eightDApi = {
  list: (params = {}) => http.get('/api/8d/list', params),
  save: (data) => http.post('/api/8d/save', data),
  submit: (data) => http.post('/api/8d/submit', data)
};

export const capaApi = {
  list: (params = {}) => http.get('/api/capa/list', params),
  save: (data) => http.post('/api/capa/save', data),
  verify: (data) => http.post('/api/capa/verify', data)
};
