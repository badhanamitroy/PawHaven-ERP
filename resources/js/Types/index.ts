export interface MembershipSummary {
    role: string;
    branch_id: number | null;
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: string | null;
    avatar_url: string | null;
    email_verified: boolean;
    is_admin: boolean;
    is_shop_owner: boolean;
    is_staff: boolean;
    is_seller: boolean;
    is_customer: boolean;
    membership: MembershipSummary | null;
}

export interface BrandMeta {
    name: string;
    tagline: string;
}

export interface FlashMessages {
    status: string | null;
    success: string | null;
    error: string | null;
    warning: string | null;
    info: string | null;
}

export interface SeoMeta {
    title?: string;
    description?: string;
    canonical?: string;
    og_type?: string;
    og_image?: string | null;
}

export interface SharedProps extends Record<string, unknown> {
    auth: {
        user: AuthUser | null;
    };
    brand: BrandMeta;
    flash: FlashMessages;
    errors: Record<string, string>;
    meta?: SeoMeta;
    csrf_token: string;
}
