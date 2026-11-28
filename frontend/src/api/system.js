import { downloadFile, http } from '../utils/request';

export const userApi = {
  list: (params) => http.get('/api/user/list', params),
  detail: (id) => http.get('/api/user/detail', { id }),
  save: (data) => http.post('/api/user/save', data),
  remove: (id) => http.post('/api/user/delete', { id }),
  status: (id, status) => http.post('/api/user/status', { id, status }),
  resetPassword: (id, new_password) => http.post('/api/user/resetPassword', { id, new_password })
};
export const roleApi = {
  list: (params) => http.get('/api/role/list', params),
  detail: (id) => http.get('/api/role/detail', { id }),
  save: (data) => http.post('/api/role/save', data),
  remove: (id) => http.post('/api/role/delete', { id }),
  grant: (id, permissionIds) => http.post('/api/role/permission', { id, permission_ids: permissionIds })
};
export const deptApi = {
  tree: () => http.get('/api/dept/tree'),
  save: (data) => http.post('/api/dept/save', data),
  remove: (id) => http.post('/api/dept/delete', { id })
};
export const dictApi = {
  types: (params) => http.get('/api/dict/type/list', params),
  saveType: (data) => http.post('/api/dict/type/save', data),
  removeType: (id) => http.post('/api/dict/type/delete', { id }),
  items: (dict_code) => http.get('/api/dict/item/manageList', { dict_code }),
  saveItem: (data) => http.post('/api/dict/item/save', data),
  removeItem: (id) => http.post('/api/dict/item/delete', { id }),
  options: (dict_code) => http.get('/api/dict/item/list', { dict_code })
};
export const codeRuleApi = {
  list: (params) => http.get('/api/codeRule/list', params),
  save: (data) => http.post('/api/codeRule/save', data),
  remove: (id) => http.post('/api/codeRule/delete', { id })
};
export const logApi = { list: (params) => http.get('/api/log/list', params) };
export const fileApi = {
  list: (params) => http.get('/api/file/list', params),
  download: (id) => downloadFile('/api/file/download', { id })
};
