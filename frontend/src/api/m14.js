import { http } from '../utils/request';

export const reportApi = {
  create: (payload) => http.post('/api/report/export', { action: 'create', ...payload }, { timeout: 30000 }),
  status: (taskId) => http.post('/api/report/export', { action: 'status', task_id: taskId }, { timeout: 30000 })
};
