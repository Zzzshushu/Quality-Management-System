import { http } from '../utils/request';
const pathMap = {
  supplier: 'supplier',
  material: 'material',
  product: 'product',
  customer: 'customer',
  process: 'process',
  defect: 'defectCode'
};
export const baseDataApi = {
  list: (type, params) => http.get(`/api/${pathMap[type]}/list`, params),
  detail: (type, id) => http.get(`/api/${pathMap[type]}/detail`, { id }),
  save: (type, data) => http.post(`/api/${pathMap[type]}/save`, data),
  remove: (type, id) => http.post(`/api/${pathMap[type]}/delete`, { id })
};
export const masterOptions = {
  suppliers: (params = {}) => http.get('/api/supplier/list', { page: 1, page_size: 100, status: 1, ...params }),
  customers: (params = {}) => http.get('/api/customer/list', { page: 1, page_size: 100, status: 1, ...params })
};
