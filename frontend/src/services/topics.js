// A write can affect several views, including the system audit trail.
export const affectedPages = {
  catalog: ['menu', 'categories', 'dashboard', 'orders', 'bep-bar', 'inventory'],
  dining: ['areas-tables', 'reservations', 'orders', 'bep-bar', 'complaints', 'cashier'],
  orders: ['orders', 'areas-tables', 'reservations', 'bep-bar', 'cashier', 'inventory', 'dashboard', 'finance'],
  kitchen: ['bep-bar', 'orders', 'inventory', 'cashier', 'dashboard'],
  complaints: ['complaints'],
  inventory: ['inventory', 'dashboard', 'bep-bar', 'orders', 'finance'],
  cashier: ['cashier', 'dashboard', 'finance', 'orders', 'areas-tables', 'reservations', 'bep-bar', 'inventory'],
  hr: ['hr', 'finance', 'cashier', 'orders', 'reservations', 'complaints', 'inventory', 'bep-bar'],
  finance: ['finance', 'dashboard', 'cashier'],
  support: ['system'],
  access: ['system', 'hr'],
}

export function affects(topic, page) {
  return topic === 'refresh' || (Object.hasOwn(affectedPages, topic)
    && (page === 'system' || affectedPages[topic].includes(page)))
}
