import { defineStore } from 'pinia';
import { ref } from 'vue';
import { dictApi } from '../api/system';

const CACHE_PREFIX = 'qms_dict_';

function storageKey(dictCode) {
  return CACHE_PREFIX + dictCode;
}

export const useDictionaryStore = defineStore('dictionaries', () => {
  const cache = ref({});

  function loadLocal(dictCode) {
    try {
      const raw = uni.getStorageSync(storageKey(dictCode));
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  }

  function setLocal(dictCode, options) {
    cache.value[dictCode] = options;
    try {
      uni.setStorageSync(storageKey(dictCode), JSON.stringify(options));
    } catch {
      // storage may be full; in-memory cache still works.
    }
  }

  async function load(dictCode, { force = false } = {}) {
    if (!dictCode) return [];
    if (!force && cache.value[dictCode]) return cache.value[dictCode];
    const cached = force ? null : loadLocal(dictCode);
    if (cached) {
      cache.value[dictCode] = cached;
      return cached;
    }
    const options = await dictApi.options(dictCode);
    const normalized = Array.isArray(options) ? options.filter((item) => Number(item.status) === 1) : [];
    setLocal(dictCode, normalized);
    return normalized;
  }

  function invalidate(dictCode) {
    if (dictCode) {
      delete cache.value[dictCode];
      uni.removeStorageSync(storageKey(dictCode));
      return;
    }
    cache.value = {};
    try {
      const keys = uni.getStorageInfoSync()?.keys || [];
      keys.filter((key) => key.startsWith(CACHE_PREFIX)).forEach((key) => uni.removeStorageSync(key));
    } catch {
      // ignore storage inspection failures
    }
  }

  return { cache, load, invalidate };
});
