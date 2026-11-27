export interface User {
    id: number;
    name: string;
    email: string;
    google_id?: string | null;
    avatar?: string | null;
    email_verified_at?: string;
    global_role?: string;
    cs_code?: string;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
        has_password?: boolean;
    };
};
