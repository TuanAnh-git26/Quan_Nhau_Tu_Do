// One permission map for navigation, background reads and visible tabs.
const rights = {
  orders: ['UC5.2', 'UC5.4'],
  invoices: ['UC5.2', 'UC5.3', 'UC5.4', 'UC5.5'],
  shift: ['UC5.6'],
  employees: ['UC6.1'], contracts: ['UC6.1'], positions: ['UC6.1'],
  shifts: ['UC6.2'], attendance: ['UC6.2', 'UC6.3'], payrolls: ['UC6.4'],
  dashboard: ['UC6.1', 'UC6.2', 'UC6.4'],
}
export function allowed(user, section) {
  const granted = user?.Quyen || []
  return granted.includes('*') || rights[section].some(code => granted.includes(code))
}
