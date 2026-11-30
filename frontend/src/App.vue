<script setup>
import { onLaunch } from '@dcloudio/uni-app';
import { useAuthStore } from './store/auth';

onLaunch(() => {
  const auth = useAuthStore();
  if (auth.token) {
    auth.loadProfile().catch(() => auth.clearSession());
  }
});
</script>

<style>
page {
  --qms-primary: #1769e0;
  --qms-primary-hover: #1257bf;
  --qms-primary-soft: #eef4ff;
  --qms-navy: #10233f;
  --qms-bg: #f4f7fb;
  --qms-surface: #ffffff;
  --qms-surface-muted: #f8fafc;
  --qms-heading: #1d2b44;
  --qms-text: #172033;
  --qms-text-secondary: #64748b;
  --qms-text-muted: #8893a4;
  --qms-border: #e2e8f2;
  --qms-border-strong: #d8e0eb;
  --qms-success: #16864b;
  --qms-success-soft: #e8f8ef;
  --qms-warning: #b66a00;
  --qms-warning-soft: #fff7e6;
  --qms-danger: #c73535;
  --qms-danger-soft: #fff0f0;
  --qms-header-muted: #b8cdf5;
  --qms-header-gradient:
    radial-gradient(circle at 82% 12%, rgba(63, 143, 234, 0.36), transparent 30%),
    linear-gradient(120deg, #10233f, #17549d);
  --qms-shadow: 0 8px 28px rgba(25, 45, 80, 0.07);
  --qms-radius: 12px;
  background: var(--qms-bg);
  color: var(--qms-text);
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Microsoft YaHei', sans-serif;
  font-size: 14px;
}
* {
  box-sizing: border-box;
}
button {
  border: 0;
  border-radius: 7px;
  font-family: inherit;
  font-weight: 600;
  cursor: pointer;
  transition:
    background-color 0.18s ease,
    color 0.18s ease,
    border-color 0.18s ease,
    box-shadow 0.18s ease;
}
button:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}
.page-card {
  background: var(--qms-surface);
  border: 1px solid rgba(226, 232, 242, 0.8);
  border-radius: var(--qms-radius);
  padding: 18px;
  box-shadow: var(--qms-shadow);
}
.toolbar-panel,
.table-panel,
.filter-panel {
  background: var(--qms-surface) !important;
  border-color: var(--qms-border) !important;
  border-radius: var(--qms-radius) !important;
  box-shadow: var(--qms-shadow);
}
.module-head,
.hero {
  color: #fff !important;
  background: var(--qms-header-gradient) !important;
  border: 1px solid rgba(148, 184, 241, 0.22);
  box-shadow: 0 14px 34px rgba(16, 35, 63, 0.16) !important;
}
.module-head .eyebrow,
.hero .eyebrow {
  color: var(--qms-header-muted) !important;
}
.toolbar {
  display: flex;
  gap: 10px;
  align-items: center;
  flex-wrap: wrap;
  margin-bottom: 16px;
}
.input,
.select {
  height: 36px;
  border: 1px solid var(--qms-border-strong);
  border-radius: 7px;
  padding: 0 11px;
  background: var(--qms-surface);
  color: var(--qms-text);
  min-width: 160px;
  outline: none;
  transition:
    border-color 0.18s ease,
    box-shadow 0.18s ease;
}
.input:focus,
.select:focus {
  border-color: var(--qms-primary);
  box-shadow: 0 0 0 3px rgba(23, 105, 224, 0.1);
}
.primary {
  background: var(--qms-primary);
  color: #fff;
  border-radius: 7px;
  padding: 8px 16px;
}
.primary:hover {
  background: var(--qms-primary-hover);
}
.secondary {
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  border-radius: 7px;
  padding: 8px 16px;
}
.secondary:hover {
  background: #e2ecff;
}
.danger {
  background: var(--qms-danger-soft);
  color: var(--qms-danger);
  border-radius: 7px;
  padding: 6px 12px;
}
button.primary,
button.create-button,
.primary-button {
  background: var(--qms-primary) !important;
  color: #fff !important;
}
button.primary:hover,
button.create-button:hover,
.primary-button:hover {
  background: var(--qms-primary-hover) !important;
}
button.secondary {
  background: var(--qms-primary-soft) !important;
  color: var(--qms-primary) !important;
}
button.secondary:hover {
  background: #e2ecff !important;
}
.table {
  width: 100%;
  border-collapse: collapse;
}
.table th,
.table td {
  border-bottom: 1px solid var(--qms-border);
  padding: 10px 8px;
  text-align: left;
  vertical-align: top;
}
.table th {
  background: var(--qms-surface-muted) !important;
  color: var(--qms-text-secondary) !important;
  font-weight: 600;
}
.muted {
  color: var(--qms-text-muted);
}
.modal-mask {
  position: fixed;
  inset: 0;
  background: rgba(12, 20, 36, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 50;
  padding: 20px;
}
.modal {
  width: min(720px, 96vw);
  max-height: 88vh;
  overflow: auto;
  background: #fff;
  border-radius: 14px;
  padding: 20px;
}
.form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}
.form-item label {
  display: block;
  margin-bottom: 6px;
  color: var(--qms-text-secondary);
}
.form-item .input,
.form-item .select {
  width: 100%;
}
.actions {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}
.error {
  color: var(--qms-danger);
  margin: 10px 0;
}
.pager {
  display: flex;
  justify-content: flex-end;
  align-items: center;
  gap: 12px;
  margin-top: 14px;
}
.tag {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  font-size: 12px;
}
@media (max-width: 760px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
  .table {
    min-width: 720px;
  }
  .table-wrap {
    overflow-x: auto;
  }
}
</style>
