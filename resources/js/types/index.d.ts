export interface User {
    id: number;
    name: string;
    email: string;
    google_id?: string | null;
    avatar?: string | null;
    email_verified_at?: string;
    global_role?: string;
    cs_code?: string;
    is_active?: boolean;
    created_at?: string;
}

export interface TeamPermissions {
    is_manager: boolean;
    can_manage_all_data: boolean;
    can_edit_orders: boolean;
    can_delete_orders: boolean;
    can_edit_ads: boolean;
    can_delete_ads: boolean;
    can_verify_ads: boolean;
    can_reconcile_cod: boolean;
    can_manage_jd_payouts: boolean;
    can_manage_ai_settings: boolean;
    can_input_order: boolean;
    can_input_ads: boolean;
    lock_advertiser_to_self: boolean;
    lock_cs_to_self: boolean;
    role_summary: string;
    is_advertiser: boolean;
    is_junior_dealer: boolean;
    is_cs: boolean;
    handling_mode: string;
    team_role?: string | null;
    has_active_team: boolean;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
        has_password?: boolean;
        is_team_finance?: boolean;
        is_team_leader?: boolean;
        permissions?: TeamPermissions | null;
    };
    flash?: {
        success?: string | null;
        error?: string | null;
        status?: string | null;
    };
};
