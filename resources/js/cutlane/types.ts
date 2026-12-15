export type Page<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};
export type Tenant = {
    id?: number;
    slug: string;
    name: string;
    status?: string;
};
export type Membership = Tenant & {
    role: 'partner' | 'barber';
};
export type Person = {
    id: number;
    name: string;
    email: string;
    platform_role: 'admin' | 'customer';
    is_suspended?: boolean;
    email_verified_at?: string | null;
};
export type Me = {
    user: Person;
    memberships: Page<Membership>;
};
export type Branch = {
    id: number;
    name: string;
    slug: string;
    address: string | null;
    phone?: string | null;
    timezone: string;
    is_active?: boolean;
};
export type Service = {
    id: number;
    name: string;
    slug?: string;
    description?: string | null;
    duration_minutes: number;
    price_minor: number;
    is_active?: boolean;
};
export type Barber = {
    id: number;
    branch_id: number;
    membership_id?: number;
    display_name: string;
    bio: string | null;
    is_active?: boolean;
};
export type Catalog = {
    tenant: Tenant;
    branches: Page<Branch>;
    services: Page<Service>;
    barbers: Page<Barber>;
};
export type Payment = { reference: string; status: string; amount_minor: number; currency: string; expires_at: string | null; paid_at: string | null; qr_content: string | null };
export type Booking = {
    payment?: Payment | null;
    reference: string;
    tenant?: string;
    branch_id?: number;
    barber_profile_id?: number;
    status: string;
    starts_at: string;
    ends_at: string;
    total_minor: number;
    currency: string;
    hold_until?: string | null;
    payment_mode: string | null;
    notes?: string | null;
    items?: {
        service_id: number;
        service_name: string;
        duration_minutes: number;
        price_minor: number;
    }[];
};
export type Availability = {
    date: string;
    timezone: string;
    duration_minutes: number;
    total_minor: number;
    currency: string;
    slots: string[];
    guaranteed: false;
};
export type Staff = {
    id: number;
    user_id: number;
    role: string;
    status: string;
};
export type Hours = {
    weekly_hours: Page<{
        id: number;
        weekday: number;
        starts_at: string;
        ends_at: string;
    }>;
    time_off: Page<{
        id: number;
        starts_at: string;
        ends_at: string;
    }>;
    services: Page<{
        id: number;
        service_id: number;
    }>;
};
export type Area = 'customer' | 'admin' | 'partner' | 'barber' | 'shared' | 'switcher';
