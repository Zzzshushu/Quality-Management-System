import { http } from '../utils/request';

export const fqcApi = {
  fqcOrders: (params = {}) => http.get('/api/fqc/order/list', params),
  judgeFqc: (data) => http.post('/api/fqc/order/judge', data),
  oqcShipments: (params = {}) => http.get('/api/oqc/shipment/list', params),
  judgeOqc: (data) => http.post('/api/oqc/shipment/judge', data)
};
