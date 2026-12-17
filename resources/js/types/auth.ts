export type User = {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    guard: 'patient' | 'web' | null;
    patient: User | null;
    staff: User | null;
    user: User | null;
    isAdmin?: boolean;
    roles?: string[];
    permissions?: string[];
};
