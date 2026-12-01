const groupOrder = [
  { key: 'inspection', label: '检验业务' },
  { key: 'improvement', label: '异常与改进' },
  { key: 'quality', label: '质量管理' },
  { key: 'reporting', label: '数据与报表' },
  { key: 'settings', label: '基础设置' }
];

const pages = {
  'pages/iqc/lots/index': ['inspection', 'iqc-lots', 'IQC 来料批次'],
  'pages/iqc/orders/index': ['inspection', 'iqc', 'IQC 检验单'],
  'pages/ipqc/index': ['inspection', 'ipqc', 'IPQC 巡检与停线'],
  'pages/fqc/index': ['inspection', 'fqc', 'FQC/OQC 检验'],
  'pages/ncr/index': ['improvement', 'ncr', '不合格与 MRB'],
  'pages/complaint/index': ['improvement'],
  'pages/lab/index': ['quality', 'lab', '实验室与测试'],
  'pages/document/index': ['quality', 'document', '体系文件与稽核'],
  'pages/npi/index': ['quality', 'npi', 'NPI 项目'],
  'pages/supplier-quality/index': ['quality', 'supplier-quality', '供应商质量'],
  'pages/quality-dashboard/index': ['reporting', 'dashboard', '品质看板'],
  'pages/report/index': ['reporting', 'report', 'Excel 报表导出']
};

const complaintTabs = [
  { key: 'complaint', label: '客诉处理', permission: 'cmp:list' },
  { key: '8d', label: '8D 报告', permission: 'd8:list' },
  { key: 'capa', label: 'CAPA 改进', permission: 'capa:list' }
];

const settingsSections = [
  {
    key: 'settings-organization', label: '组织与权限',
    tabs: [['system:user:list'], ['system:role:list'], ['system:dept:list']]
  },
  {
    key: 'settings-rules', label: '系统规则',
    tabs: [['system:dictType:list'], ['system:codeRule:list']]
  },
  {
    key: 'settings-master-data', label: '基础资料',
    tabs: [
      ['base:supplier:list', '供应商'],
      ['base:material:list', '物料'],
      ['base:product:list', '产品'],
      ['base:customer:list', '客户'],
      ['base:process:list', '工序'],
      ['base:defect:list', '不良代码']
    ]
  },
  {
    key: 'settings-standards', label: '检验标准',
    tabs: [['std:item:list'], ['std:plan:list'], ['std:sip:list']]
  }
];

const iqcSection = {
  key: 'inspection-iqc', label: 'IQC 来料检验',
  tabs: [['iqc-lots', '来料批次'], ['iqc', '检验单']]
};

const complaintSection = {
  key: 'improvement-complaint', label: '客诉与改进', pageOwnsTabs: true,
  tabs: [['complaint'], ['8d'], ['capa']]
};

function menuLeaves(nodes) {
  return nodes.filter((node) => Number(node.perm_type) === 1).flatMap((node) => {
    const children = menuLeaves(node.children || []);
    return children.length ? children : node.component ? [node] : [];
  });
}

function combineSections(entries, sections) {
  const byKey = new Map(entries.map((entry) => [entry.key, entry]));
  const combined = sections.map((section) => {
    const tabs = section.tabs.flatMap(([key, label]) => {
      const entry = byKey.get(key);
      if (!entry) return [];
      byKey.delete(key);
      return [{ ...entry, tabLabel: label || entry.label }];
    });
    return { ...tabs[0], key: section.key, label: section.label, tabs, pageOwnsTabs: section.pageOwnsTabs };
  }).filter((section) => section.tabs.length);
  return [...combined, ...byKey.values()];
}

export function sidebarEntries(group) {
  if (group.key === 'settings') return combineSections(group.entries, settingsSections);
  if (group.key === 'inspection') return combineSections(group.entries, [iqcSection]);
  if (group.key === 'improvement') {
    const independent = group.entries.filter((entry) => entry.key === 'ncr');
    const related = group.entries.filter((entry) => entry.key !== 'ncr');
    return [...independent, ...combineSections(related, [complaintSection])];
  }
  return group.entries;
}

export function workspaceGroups(menu, permissions) {
  const authorized = new Set(permissions);
  const groups = Object.fromEntries(groupOrder.map(({ key }) => [key, []]));

  for (const item of menuLeaves(menu)) {
    const page = pages[item.component];
    // Container permissions can be present as ancestors of an authorized action.
    if (!page && !/^pages\/(base|std|system)\/.+\/index$/.test(item.component)) continue;
    const [group, key, label] = page || ['settings'];
    const query = (item.path || '').split('?')[1];
    const params = Object.fromEntries(
      (query ? query.split('&') : []).map((pair) => {
        const [name, value = ''] = pair.split('=');
        return [name, decodeURIComponent(value)];
      })
    );
    if (item.component === 'pages/complaint/index') {
      for (const tab of complaintTabs.filter((entry) => authorized.has(entry.permission))) {
        groups[group].push({ ...tab, component: item.component, params: { ...params, tab: tab.key } });
      }
      continue;
    }
    if (!authorized.has(item.perm_code)) continue;
    const entry = { key: key || item.perm_code, label: label || item.perm_name, component: item.component, params };
    groups[group].push(entry);
  }

  return groupOrder.map((group) => ({ ...group, entries: groups[group.key] })).filter((group) => group.entries.length);
}

export function workspaceUrl(item, params = {}) {
  const query = Object.entries({ ...item.params, ...params })
    .map(([name, value]) => `${encodeURIComponent(name)}=${encodeURIComponent(value)}`)
    .join('&');
  return `/${item.component}${query ? `?${query}` : ''}`;
}
