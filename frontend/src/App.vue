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
  --qms-primary: #185cba;
  --qms-primary-hover: #124b9a;
  --qms-primary-soft: #eef4ff;
  --qms-navy: #10233f;
  --qms-bg: #f2f5f9;
  --qms-surface: #ffffff;
  --qms-surface-muted: #f8fafc;
  --qms-heading: #182a42;
  --qms-text: #172033;
  --qms-text-secondary: #52647b;
  --qms-text-muted: #607087;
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
  color: var(--qms-module-ink, #fff) !important;
  background: var(--qms-module-background, var(--qms-header-gradient)) !important;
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
/* #ifdef H5 */
page {
  --qms-primary: #176067;
  --qms-primary-hover: #10494e;
  --qms-primary-soft: #e7f2ef;
  --qms-navy: #20343b;
  --qms-bg: #f1f4f3;
  --qms-surface-muted: #f7faf9;
  --qms-heading: #17282e;
  --qms-text: #213239;
  --qms-text-secondary: #56666e;
  --qms-text-muted: #596a72;
  --qms-border: #dce3e4;
  --qms-border-strong: #cbd5d7;
  --qms-table-head: #eaf0ef;
  --qms-neutral-soft: #edf0f1;
  --qms-success: #26624c;
  --qms-success-ink: var(--qms-success);
  --qms-success-soft: #e7f3ea;
  --qms-warning: #815210;
  --qms-warning-ink: var(--qms-warning);
  --qms-warning-soft: #fcf3df;
  --qms-danger: #9b382e;
  --qms-danger-ink: var(--qms-danger);
  --qms-danger-soft: #f8e8e4;
  --qms-header-gradient: var(--qms-navy);
  --qms-radius: 5px;
  --qms-shadow: none;
}

/* Keep shared styles on H5 while each page controls its own layout. */
.shell.workspace :is(.module-head, .hero) {
  color: var(--qms-heading) !important;
  background: var(--qms-surface) !important;
  border: 1px solid var(--qms-border);
  border-radius: var(--qms-radius);
  box-shadow: none !important;
}
.shell.workspace :is(.module-head, .hero) :is(.eyebrow, .module-sub, .hero-sub, .stat-label, .freshness) {
  color: var(--qms-text-secondary) !important;
}
.shell.workspace :is(.head-stat, .hero-badge) {
  border: 1px solid var(--qms-border);
  border-radius: var(--qms-radius);
  background: var(--qms-surface-muted);
}
.shell.workspace .head-stat.danger-stat {
  background: var(--qms-danger-soft);
  color: var(--qms-danger);
}
.shell.workspace .hero-badge :is(uni-text, span) {
  color: var(--qms-primary);
}
.shell.workspace .hero-badge uni-view {
  color: var(--qms-text-secondary);
}
.shell.workspace :is(.page-card, .panel, .kpi-card, .metric-card) {
  border-color: var(--qms-border);
  border-radius: var(--qms-radius);
  box-shadow: none;
}
.shell.workspace :is(.modal, .modal-card) {
  border-radius: var(--qms-radius);
}
.shell.workspace :is(.input, .select, .date-trigger, .picker-value, .report-option) {
  border-color: var(--qms-border-strong);
  border-radius: 4px;
}
.shell.workspace :is(.input, .select):focus-within {
  border-color: var(--qms-primary);
  box-shadow: 0 0 0 2px var(--qms-primary-soft);
}
.shell.workspace :is(.field, .form-field, .filter-field) > :is(uni-input, select) {
  min-height: 36px;
  border: 1px solid var(--qms-border-strong);
  border-radius: 4px;
  background: var(--qms-surface);
  color: var(--qms-text);
}
.shell.workspace :is(.field, .form-field, .filter-field) > uni-input {
  display: flex;
  align-items: center;
  padding: 0 9px;
}
.shell.workspace :is(.field, .form-field, .filter-field) > uni-input .uni-input-input {
  border: 0;
  padding: 0;
  box-shadow: none;
}
.shell.workspace :is(.field, .form-field, .filter-field) > :is(uni-input, select):focus-within {
  border-color: var(--qms-primary);
}
.shell.workspace :is(button, uni-button):is(.primary, .secondary, .danger, .create-button, .primary-button, .export-button, .download-button, .ghost-button) {
  border-radius: 4px;
}
.shell.workspace :is(uni-button, button):is(.primary, .create-button, .primary-button, .export-button, .download-button) {
  color: white;
  background: var(--qms-primary);
}
.shell.workspace :is(uni-button, button):is(.primary, .create-button, .primary-button, .export-button, .download-button):hover {
  background: var(--qms-primary-hover);
}
.shell.workspace :is(uni-button, button):is(.secondary, .patrol-button),
.shell.workspace .ghost-button {
  color: var(--qms-primary) !important;
  background: var(--qms-surface) !important;
  border: 1px solid var(--qms-border-strong);
}
.shell.workspace :is(uni-button, button):is(.secondary, .patrol-button):hover,
.shell.workspace .ghost-button:hover {
  color: var(--qms-primary-hover) !important;
  background: var(--qms-primary-soft) !important;
}
.shell.workspace .tabs .tab {
  border-radius: 4px;
  background: var(--qms-surface);
  color: var(--qms-text-secondary);
}
.shell.workspace .tabs .tab.active {
  background: var(--qms-primary-soft);
  color: var(--qms-primary-hover);
  box-shadow: inset 0 -2px var(--qms-primary);
}
.shell.workspace .report-option.active {
  border-color: var(--qms-primary);
  background: var(--qms-primary-soft);
  box-shadow: none;
}
.shell.workspace .option-radio uni-view {
  background: var(--qms-primary);
}
.shell.workspace .task-panel .empty-icon {
  border-radius: 4px;
  background: var(--qms-neutral-soft);
  color: var(--qms-primary);
}
.shell.workspace :is(.stat-number, .metric-value, .kpi-value, .panel-total, .table, .data-table) {
  font-variant-numeric: tabular-nums;
}
.shell.workspace :is(.table-wrap, .workspace-list, .inspection-list) th {
  background: var(--qms-table-head) !important;
  color: var(--qms-text-secondary) !important;
}
.shell.workspace :is(.table-wrap, .workspace-list, .inspection-list) tbody tr:nth-child(even) td {
  background: var(--qms-surface);
}
.shell.workspace :is(.table-wrap, .workspace-list, .inspection-list) tbody tr:hover td {
  background: var(--qms-surface-muted);
}
.shell.workspace :is(.badge, .inspection-status, .catalog-status, .lot-status, .status-badge, .result-badge, .approval-badge, .stop-badge, .status-pill) {
  border-radius: 3px;
}
.shell.workspace :is(.badge.wait, .badge.warn, .lot-status.doing, .result-badge.warn, .status-warning, .status-pending),
.shell.workspace :is(.report-table, .capa-table, .improve-table, .document-table) .badge.review {
  color: var(--qms-warning);
  background: var(--qms-warning-soft);
}
.shell.workspace :is(.badge.bad, .lot-status.bad, .result-badge.bad, .approval-badge.bad, .stop-badge.active, .status-alert, .status-failed) {
  color: var(--qms-danger);
  background: var(--qms-danger-soft);
}
.shell.workspace :is(.badge.ok, .lot-status.ok, .result-badge.ok, .approval-badge.ok, .stop-badge.recovered, .status-ok, .status-success) {
  color: var(--qms-success);
  background: var(--qms-success-soft);
}
.shell.workspace :is(.status-badge.ok, .badge.status.ok, .status-no_data, .status-idle) {
  color: var(--qms-text-secondary);
  background: var(--qms-neutral-soft);
}
.shell.workspace :is(.badge.review, .badge.testing, .badge.active, .status-running) {
  color: var(--qms-primary-hover);
  background: var(--qms-primary-soft);
}
.shell.workspace :is(.badge.closed, .badge.muted-badge, .badge.replied) {
  color: var(--qms-text-secondary);
  background: var(--qms-neutral-soft);
}
.login-page .login-panel {
  border: 1px solid var(--qms-border);
  border-radius: var(--qms-radius);
  background: var(--qms-surface);
  box-shadow: none;
}
.login-page .logo {
  background: var(--qms-primary);
  border-radius: 4px;
}

/* Keep native fields and the inner controls rendered by uni-app aligned. */
uni-page-body :is(input, select, textarea),
uni-page-body :is(.uni-input-placeholder, .uni-textarea-placeholder) {
  font-size: 10pt;
}

uni-page-body :is(input, textarea, .uni-input-placeholder, .uni-textarea-placeholder),
uni-page-body :is(input, textarea)::placeholder {
  color: var(--qms-text);
}

/* uni-app renders its H5 button component as uni-button. */
.workspace :is(uni-button, button):is(.primary, .secondary, .danger, .success, .create-button, .primary-button, .patrol-button, .danger-solid, .approve, .reject, .small) {
  display: inline-flex;
  width: auto;
  min-height: 36px;
  margin: 0;
  padding: 0 13px;
  align-items: center;
  justify-content: center;
  font-size: 14px;
  font-weight: 600;
  line-height: 1.35;
  text-align: center;
  white-space: normal;
}
.workspace :is(uni-button, button):is(.primary, .secondary, .danger, .success, .create-button, .primary-button, .patrol-button, .danger-solid, .approve, .reject, .small)::after {
  border: 0;
}
.workspace :is(uni-button, button).small,
.workspace .pager :is(uni-button, button) {
  min-height: 30px;
  padding: 0 10px;
  font-size: 12px;
}
.workspace :is(uni-button, button)[disabled] {
  opacity: 0.55;
  cursor: not-allowed;
}
.workspace :is(uni-button, button) + :is(uni-button, button) {
  margin-inline-start: 0;
}
.workspace .pager {
  justify-content: flex-end;
  flex-wrap: wrap;
}
.workspace :is(uni-button, button, .table-wrap, .qms-table-wrap):focus-visible {
  outline: 2px solid var(--qms-primary);
  outline-offset: -2px;
}

.workspace .workspace-list {
  overflow: auto;
  max-height: 55vh;
  border: 1px solid var(--qms-border);
  border-radius: var(--qms-radius);
}

.workspace .workspace-list table {
  border-collapse: separate;
  border-spacing: 0;
}

.workspace .workspace-list th {
  position: sticky;
  top: 0;
  z-index: 2;
  white-space: nowrap;
  background: var(--qms-table-head) !important;
  color: var(--qms-text-secondary) !important;
}

.workspace .workspace-list td {
  background: var(--qms-surface);
}

.workspace .workspace-list tbody tr:nth-child(even) td {
  background: var(--qms-surface-muted);
}

.workspace .workspace-list tbody tr:hover td {
  background: var(--qms-primary-soft);
}

.workspace .workspace-dialog {
  display: flex;
  flex-direction: column;
  max-height: min(90vh, 90dvh);
  overflow: hidden;
  padding: 0;
}

.workspace .workspace-dialog-body {
  min-height: 0;
  overflow: auto;
  overscroll-behavior: contain;
  padding: 14px 16px;
}

.workspace .workspace-dialog > :is(.modal-title, .modal-actions) {
  flex-shrink: 0;
  margin: 0;
  padding: 12px 16px;
}
.workspace .workspace-dialog > .modal-title {
  border-bottom: 1px solid var(--qms-border);
}
.workspace .workspace-dialog > .modal-actions {
  border-top: 1px solid var(--qms-border);
  flex-wrap: wrap;
}

@media (min-width: 541px) {
  .workspace .workspace-list table:has(.workspace-row-operations) :is(th:last-child, td:last-child:not([colspan])) {
    position: sticky;
    right: 0;
    min-width: 96px;
    box-shadow: -1px 0 var(--qms-border);
  }
  .workspace .workspace-list table:has(.workspace-row-operations) td:last-child:not([colspan]) {
    z-index: 1;
  }
  .workspace .workspace-list .workspace-row-operations {
    z-index: 3;
  }
}

@media (max-width: 760px) {
  .workspace .workspace-list {
    max-height: none;
  }
  .workspace .workspace-dialog .form-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
/* #endif */

.quality-detail .catalog-heading {
  font-size: 16px;
  font-weight: 700;
  margin-bottom: 12px;
  color: var(--qms-heading);
}
.quality-detail .toolbar .muted {
  margin-inline-start: auto;
}
.quality-detail .catalog-status {
  border-radius: 999px;
  padding: 3px 8px;
  color: var(--qms-text-secondary);
  background: #edf1f6;
  white-space: nowrap;
}
.item-catalog .catalog-status[data-status="1"],
.sip-catalog .catalog-status[data-status="2"] {
  color: var(--qms-success);
  background: var(--qms-success-soft);
}
.sip-catalog .catalog-status[data-status="1"] {
  color: #895100;
  background: var(--qms-warning-soft);
}
.quality-detail :is(.field, .form-field) {
  min-width: 0;
  color: var(--qms-text-secondary);
}
.quality-detail :is(.field, .form-field) :is(input, select, textarea) {
  max-width: 100%;
}
.quality-detail .toolbar :is(.input, .select) {
  min-width: 0;
  max-width: 100%;
}
.quality-detail .workspace-list th,
.quality-detail .workspace-list td {
  padding: 10px 12px;
}
@media (max-width: 540px) {
  .quality-detail .toolbar .input {
    flex: 1 0 100%;
  }
  .quality-detail .toolbar .select {
    flex: 1 1 120px;
  }
}
</style>
