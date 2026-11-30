import { http } from '../utils/request';

export const iqcApi = {
  lots: (params = {}) => http.get('/api/iqc/lot/list', params),
  saveLot: (data) => http.post('/api/iqc/lot/save', data),
  orders: (params = {}) => http.get('/api/iqc/order/list', params),
  saveOrder: (data) => http.post('/api/iqc/order/save', data),
  judge: (data) => http.post('/api/iqc/order/judge', data),
  createNcr: (data) => http.post('/api/iqc/ncr/create', data)
};
