import { API_BASE_URL, TOKEN_KEY } from '../config';

let loadingCount = 0;
let lastErrorToast = { message: '', at: 0 };

function normalizeError(result) {
  const error = new Error(result?.message || '请求失败');
  error.code = result?.code || 500;
  error.data = result?.data;
  return error;
}

function showError(message, options) {
  if (options.silent || !message) return;
  const now = Date.now();
  if (lastErrorToast.message === message && now - lastErrorToast.at < 800) return;
  lastErrorToast = { message, at: now };
  uni.showToast({ title: message, icon: 'none', duration: 2000 });
}

function startLoading(options) {
  if (!options.loading) return;
  loadingCount += 1;
  if (loadingCount === 1) uni.showLoading({ title: options.loadingText || '处理中', mask: true });
}

function stopLoading() {
  if (loadingCount === 0) return;
  loadingCount -= 1;
  if (loadingCount === 0) uni.hideLoading();
}

function handleUnauthorized(options) {
  uni.removeStorageSync(TOKEN_KEY);
  if (!options.skipAuthRedirect) uni.reLaunch({ url: '/pages/login/index' });
}

function shouldRetry(method, retryable) {
  return retryable && String(method).toUpperCase() === 'GET';
}

export function request(method, path, data = {}, options = {}) {
  const retryLimit =
    options.retry === undefined
      ? String(method).toUpperCase() === 'GET'
        ? 1
        : 0
      : Math.max(0, Number(options.retry) || 0);
  const retryDelay = Math.max(0, Number(options.retryDelay) || 300);

  const attempt = (remaining) =>
    new Promise((resolve, reject) => {
      const token = uni.getStorageSync(TOKEN_KEY);
      startLoading(options);
      uni.request({
        url: `${API_BASE_URL}${path}`,
        method,
        data,
        timeout: options.timeout || 20000,
        header: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          ...(token ? { Authorization: `Bearer ${token}` } : {}),
          ...(options.header || {})
        },
        success(response) {
          const body = response.data || {};
          if (body.code === 0) {
            stopLoading();
            resolve(body.data);
            return;
          }
          if (body.code === 401) {
            handleUnauthorized(options);
            stopLoading();
            reject(normalizeError(body));
            return;
          }
          const error = normalizeError(body);
          if (shouldRetry(method, remaining > 0 && error.code >= 500)) {
            stopLoading();
            setTimeout(() => attempt(remaining - 1).then(resolve, reject), retryDelay);
            return;
          }
          showError(error.message, options);
          stopLoading();
          reject(error);
        },
        fail(error) {
          if (shouldRetry(method, remaining > 0)) {
            stopLoading();
            setTimeout(() => attempt(remaining - 1).then(resolve, reject), retryDelay);
            return;
          }
          const failure = new Error(error.errMsg || '网络连接失败');
          showError(failure.message, options);
          stopLoading();
          reject(failure);
        }
      });
    });

  return attempt(retryLimit);
}

export const http = {
  get: (path, params = {}, options = {}) => request('GET', path, params, options),
  post: (path, data = {}, options = {}) => request('POST', path, data, options)
};

export function uploadFile(path, filePath, formData = {}, options = {}) {
  return new Promise((resolve, reject) => {
    const token = uni.getStorageSync(TOKEN_KEY);
    startLoading(options);
    uni.uploadFile({
      url: `${API_BASE_URL}${path}`,
      filePath,
      name: 'file',
      formData,
      header: token ? { Authorization: `Bearer ${token}` } : {},
      success(response) {
        stopLoading();
        let body;
        try {
          body = JSON.parse(response.data);
        } catch {
          reject(new Error('上传响应格式错误'));
          return;
        }
        if (body.code === 0) {
          resolve(body.data);
          return;
        }
        if (body.code === 401) handleUnauthorized(options);
        const error = normalizeError(body);
        showError(error.message, options);
        reject(error);
      },
      fail(error) {
        stopLoading();
        const failure = new Error(error.errMsg || '上传失败');
        showError(failure.message, options);
        reject(failure);
      }
    });
  });
}

export function downloadFile(path, params = {}, options = {}) {
  return new Promise((resolve, reject) => {
    const token = uni.getStorageSync(TOKEN_KEY);
    const query = Object.entries(params)
      .filter(([, value]) => value !== undefined && value !== null && value !== '')
      .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`)
      .join('&');
    const url = `${API_BASE_URL}${path}${query ? `?${query}` : ''}`;
    startLoading(options);
    uni.request({
      url,
      method: 'GET',
      responseType: 'arraybuffer',
      timeout: 30000,
      header: token ? { Authorization: `Bearer ${token}` } : {},
      success(response) {
        stopLoading();
        if (response.statusCode === 401) {
          handleUnauthorized(options);
          reject(new Error('登录已失效'));
          return;
        }
        if (response.statusCode !== 200) {
          const failure = new Error(`下载失败：HTTP ${response.statusCode}`);
          showError(failure.message, options);
          reject(failure);
          return;
        }
        const contentType = Object.entries(response.header || {}).find(([key]) => key.toLowerCase() === 'content-type');
        if (String(contentType?.[1] || '').includes('application/json')) {
          let message = '下载失败';
          try {
            const payload = JSON.parse(new TextDecoder().decode(response.data));
            if (payload.code === 401) handleUnauthorized(options);
            message = payload.message || message;
          } catch {
            // Use the fallback message when the server returns an unreadable response.
          }
          showError(message, options);
          reject(new Error(message));
          return;
        }
        resolve(response.data);
      },
      fail(error) {
        stopLoading();
        const failure = new Error(error.errMsg || '下载失败');
        showError(failure.message, options);
        reject(failure);
      }
    });
  });
}
