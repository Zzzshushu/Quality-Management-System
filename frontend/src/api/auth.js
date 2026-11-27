import { http } from '../utils/request'
export const login = (username, password) => http.post('/api/login', { username, password })
export const logout = () => http.post('/api/logout')
export const getProfile = () => http.get('/api/user/info')
export const getMenuTree = () => http.get('/api/permission/tree')
export const changePassword = (data) => http.post('/api/user/changePassword', data)