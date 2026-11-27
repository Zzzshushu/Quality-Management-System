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