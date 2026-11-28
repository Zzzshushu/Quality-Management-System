import { API_BASE_URL, TOKEN_KEY } from '../config'

function normalizeError(result) {
  const error = new Error(result?.message || '请求失败')
  error.code = result?.code || 500
  error.data = result?.data
  return error
}

export function request(method, path, data = {}, options = {}) {
  return new Promise((resolve, reject) => {
    const token = uni.getStorageSync(TOKEN_KEY)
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
        const body = response.data || {}
        if (body.code === 0) {
          resolve(body.data)
          return
        }
        if (body.code === 401) {
          uni.removeStorageSync(TOKEN_KEY)
          if (!options.skipAuthRedirect) {
            uni.reLaunch({ url: '/pages/login/index' })
          }
        }
        reject(normalizeError(body))
      },
      fail(error) {
        reject(new Error(error.errMsg || '网络连接失败'))
      }
    })
  })
}

export const http = {
  get: (path, params = {}, options = {}) => request('GET', path, params, options),
  post: (path, data = {}, options = {}) => request('POST', path, data, options)
}

export function uploadFile(path, filePath, formData = {}) {
  return new Promise((resolve, reject) => {
    const token = uni.getStorageSync(TOKEN_KEY)
    uni.uploadFile({
      url: `${API_BASE_URL}${path}`,
      filePath,
      name: 'file',
      formData,
      header: token ? { Authorization: `Bearer ${token}` } : {},
      success(response) {
        let body
        try {
          body = JSON.parse(response.data)
        } catch {
          reject(new Error('上传响应格式错误'))
          return
        }
        if (body.code === 0) resolve(body.data)
        else reject(normalizeError(body))
      },
      fail(error) {
        reject(new Error(error.errMsg || '上传失败'))
      }
    })
  })
}

export function downloadFile(path, params = {}) {
  return new Promise((resolve, reject) => {
    const token = uni.getStorageSync(TOKEN_KEY)
    const query = Object.entries(params)
      .filter(([, value]) => value !== undefined && value !== null && value !== '')
      .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`)
      .join('&')
    const separator = query && token ? '&' : '?'
    const authQuery = token ? `token=${encodeURIComponent(token)}` : ''
    const suffix = [query, authQuery].filter(Boolean).join(separator)
    const url = `${API_BASE_URL}${path}${suffix ? `?${suffix}` : ''}`
    uni.request({
      url,
      method: 'GET',
      responseType: 'arraybuffer',
      timeout: 30000,
      header: token ? { Authorization: `Bearer ${token}` } : {},
      success(response) {
        if (response.statusCode === 401) {
          uni.removeStorageSync(TOKEN_KEY)
          uni.reLaunch({ url: '/pages/login/index' })
          reject(new Error('登录已失效'))
          return
        }
        if (response.statusCode !== 200) {
          reject(new Error(`下载失败：HTTP ${response.statusCode}`))
          return
        }
        resolve(response.data)
      },
      fail(error) {
        reject(new Error(error.errMsg || '下载失败'))
      }
    })
  })
}
