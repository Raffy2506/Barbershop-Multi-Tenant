import type { Area } from './types';
const part = encodeURIComponent;
export const urls = {
    home: '/', explore: '/barbershops', workspace: '/workspace', login: '/login', register: '/register', profile: '/settings/profile', notifications: '/notifications', invitations: '/invitations',
    shop: (slug: string) => '/barbershops/' + part(slug), book: (slug: string) => '/customer/book/' + part(slug),
    area: (area: Area, section = 'overview', slug = '') => { const root = area === 'partner' || area === 'barber' ? `/${area}/${part(slug)}` : `/${area}`; return section === 'overview' ? root : `${root}/${section}`; },
    detail: (area: Area, slug: string, reference: string) => area === 'customer' ? `/customer/reservations/${part(slug)}/${part(reference)}` : `/${area}/${part(slug)}/bookings/${part(reference)}`,
};
