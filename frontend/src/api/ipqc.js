import { http } from '../utils/request';

export const ipqcApi = {
  orders: (params = {}) => http.get('/api/ipqc/order/list', params),
  orderDetail: (id) => http.get('/api/ipqc/order/detail', { id }),
  saveFirstArticle: (data) => http.post('/api/ipqc/firstArticle/save', data),
  savePatrol: (data) => http.post('/api/ipqc/patrol/save', data),
  lineStops: (params = {}) => http.get('/api/ipqc/lineStop/list', params),
  saveLineStop: (data) => http.post('/api/ipqc/lineStop/save', data),
  approveLineStop: (data) => http.post('/api/ipqc/lineStop/approve', data),
  resumeLineStop: (data) => http.post('/api/ipqc/lineStop/resume', data)
};
