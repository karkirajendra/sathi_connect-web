// Shapes returned by /api/v1/public and /api/v1/user (see docs/api-contract.md).

export type CategoryKind = 'local' | 'trip' | 'ride';
export type ExperienceLevel = 'beginner' | 'intermediate' | 'advanced';
export type ActivityStatus = 'draft' | 'published' | 'completed' | 'cancelled';
export type JoinRequestStatus = 'pending' | 'accepted' | 'rejected' | 'cancelled';
export type ReservationStatus = 'pending' | 'confirmed' | 'rejected' | 'cancelled';
export type ConnectionStatus = 'pending' | 'accepted' | 'rejected' | 'cancelled' | 'disconnected';
export type NextAction = 'mfa_challenge' | 'mfa_enroll' | 'verify_email' | 'authenticated';

export interface Category { id: number; name: string; slug: string; kind: CategoryKind }
export interface Interest { id: number; name: string; slug: string }
export interface Location { id: number; name: string; slug: string; district: string; latitude: number; longitude: number }

export interface Platform {
    name: string;
    region: string;
    counts: { members: number; upcoming_activities: number; categories: number; meeting_points: number };
    notice: string;
}

export interface UserSummary {
    id: number;
    username: string;
    display_name: string;
    avatar_url: string | null;
    experience_level?: ExperienceLevel | null;
}

export interface Identity {
    type: 'user';
    id: number;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    full_name: string;
    username: string;
    email: string;
    email_verified: boolean;
    is_mfa_enabled: boolean;
    adult_confirmed: boolean;
}

export interface AuthState { next_action: NextAction; identity?: Identity; recovery_codes?: string[] }

export interface OwnProfile {
    id: number;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    username: string;
    email: string;
    email_verified: boolean;
    mobile: string | null;
    identity_verified: boolean;
    avatar_url: string | null;
    bio: string | null;
    location: Location | null;
    timezone: string | null;
    adult_confirmed: boolean;
    experience_level: ExperienceLevel | null;
    preferred_radius_km: number | null;
    budget_max_minor: number | null;
    currency: string | null;
    privacy: { discovery_enabled: boolean; show_area: boolean };
    interests: Interest[];
    categories: Category[];
}

export interface ConnectionState { id: number; status: ConnectionStatus; direction: 'incoming' | 'outgoing' }

export interface PublicProfile {
    id: number;
    username: string;
    display_name: string;
    avatar_url: string | null;
    bio: string | null;
    area: { name: string; district: string } | null;
    experience_level: ExperienceLevel | null;
    interests?: { id: number; name: string }[];
    categories?: { id: number; name: string }[];
    member_since: string | null;
    connection: ConnectionState | null;
}

export interface Match {
    score: number;
    known_coverage: number;
    limited_data: boolean;
    configuration_version: number;
    label: string;
    reasons: string[];
    components: Record<string, number | null>;
}

export interface HostStats { completed: number; rating: number | null; reviews: number; member_since: string | null }

export type Luggage = 'none' | 'small' | 'medium' | 'large';

export interface RouteMatch {
    pickup_ride_stop_id: number;
    dropoff_ride_stop_id: number;
    pickup_location_id?: number;
    dropoff_location_id?: number;
    pickup_name?: string | null;
    dropoff_name?: string | null;
    estimated_pickup_at: string;
    estimated_dropoff_at?: string;
    pickup_walk_m?: number;
    dropoff_walk_m?: number;
    pickup_walk_min?: number;
    dropoff_walk_min?: number;
    time_offset_min?: number;
    match_percent?: number;
    reason: string;
}

export interface RideStop { id: number; position: number; estimated_at: string; location: Location }

export interface Viewer {
    role: 'host' | 'participant' | null;
    membership: 'active' | 'left' | 'removed' | null;
    request: { id: number; status: JoinRequestStatus } | null;
    /** Place in line for a full plan or ride; `notified` once a spot opened for them. */
    waitlist?: { position: number; notified: boolean } | null;
}

export interface Activity {
    id: number;
    title: string;
    description: string;
    status: ActivityStatus;
    category: Category;
    host: UserSummary;
    meeting_location: Location;
    destination_location: Location | null;
    starts_at: string;
    ends_at: string;
    capacity: number;
    available_spots: number;
    is_full: boolean;
    estimated_cost_minor: number | null;
    currency: string;
    experience_required: ExperienceLevel | null;
    interests?: Interest[];
    itinerary?: { position: number; location: Location; planned_at: string | null; notes: string | null }[];
    ride: {
        id: number;
        vehicle_type: 'car' | 'van';
        passenger_seats: number;
        seats_available: number;
        contribution_minor: number;
        notes: string | null;
        instant_booking: boolean;
        vehicle_model: string | null;
        vehicle_colour: string | null;
        /** Last plate digits: only sent to the driver and confirmed passengers. */
        plate_suffix: string | null;
        smoking_allowed: boolean;
        pets_allowed: boolean;
        luggage: Luggage;
        quiet_ride: boolean;
        stops: RideStop[];
    } | null;
    published_at: string | null;
    cancelled_at: string | null;
    completed_at: string | null;
    viewer: Viewer | null;
    match?: Match;
    route_match?: RouteMatch;
    /** Host's track record (rides/plans completed, rating); sent on ride pages and search. */
    host_stats?: HostStats;
}

export interface Member {
    user: UserSummary;
    role: 'host' | 'participant';
    status: 'active' | 'left' | 'removed';
    joined_at: string;
    left_at: string | null;
}

export interface Reservation {
    id: number;
    status: ReservationStatus;
    join_request_id: number;
    passenger?: UserSummary;
    pickup?: RideStop;
    dropoff?: RideStop;
    requested_pickup_from: string;
    requested_pickup_to: string;
    confirmed_at: string | null;
    cancelled_at: string | null;
    ride?: { id: number; activity_id: number; title: string; status: ActivityStatus; starts_at: string; host: UserSummary | null } | null;
}

export interface JoinRequest {
    id: number;
    status: JoinRequestStatus;
    message: string | null;
    direction: 'incoming' | 'outgoing';
    requester?: UserSummary;
    activity?: { id: number; title: string; kind: CategoryKind | null; status: ActivityStatus; starts_at: string };
    reservation?: Reservation | null;
    created_at: string | null;
    decided_at: string | null;
}

export interface Connection {
    id: number;
    status: ConnectionStatus;
    direction: 'incoming' | 'outgoing';
    user: PublicProfile | null;
    updated_at: string | null;
    responded_at: string | null;
}

export interface BlockedUser { user_id: number; username: string | null; display_name: string | null; blocked_at: string | null }
export interface AvailabilityWindow { id: number; starts_at: string; ends_at: string }

export interface Review {
    id: number;
    rating: number;
    comment: string | null;
    reviewer?: UserSummary;
    activity?: { id: number; title: string; kind: CategoryKind | null };
    created_at: string | null;
}

export type ReportReason = 'harassment' | 'misleading_activity' | 'spam' | 'impersonation' | 'inappropriate_content' | 'safety_concern' | 'other';

export interface OwnReport {
    id: number;
    target_type: 'user' | 'activity' | 'message';
    reason_code: ReportReason;
    status: 'open' | 'investigating' | 'resolved' | 'dismissed';
    outcome: string | null;
    created_at: string | null;
    resolved_at: string | null;
}

export interface Dashboard {
    counts: {
        hosting_upcoming: number;
        joined_upcoming: number;
        incoming_join_requests: number;
        outgoing_join_requests: number;
        incoming_connection_requests: number;
        unread_notifications: number;
        unread_messages: number;
    };
    upcoming: { id: number; title: string; category: string; starts_at: string; meeting_location: string; role: 'host' | 'participant' }[];
    checklist?: {
        photo: boolean;
        about: boolean;
        interests: boolean;
        identity: 'verified' | 'pending' | 'missing';
        first_plan: boolean;
        discoverable: boolean;
    };
}

export interface MfaStatus { enabled: boolean; confirmed_at: string | null; mandatory: boolean; recovery_codes_remaining: number }
export interface MfaEnrollment { secret: string; otpauth_url: string; qr_svg: string }

export interface MapSettings {
    tile_url: string;
    attribution: string;
    center: [number, number];
    zoom: number;
    near_me_enabled: boolean;
    near_me_radius_km: number;
    place_search_enabled?: boolean;
}
export interface SiteSettings {
    site_name: string;
    tagline: string | null;
    description: string | null;
    copyright_text: string | null;
    contact: { email: string | null; phone: string | null; support_phone: string | null; address: string | null };
    social: Partial<Record<'facebook' | 'instagram' | 'tiktok' | 'youtube' | 'x' | 'linkedin' | 'whatsapp' | 'viber', string>>;
    logo_url: string | null;
    footer_logo_url: string | null;
    favicon_url: string | null;
    seo: { title: string | null; description: string | null; keywords: string | null };
    cookie_notice: { enabled: boolean; text: string | null };
    registration_open: boolean;
    announcement: string | null;
    map: MapSettings;
}
export interface MenuLink { label: string; href: string; new_tab: boolean }
export type CmsMenus = Record<'header' | 'footer' | 'footer_legal', MenuLink[]>;
export interface CmsSeo { title: string; description: string | null; keywords: string | null }
export interface CmsPage { title: string; slug: string; excerpt: string | null; body: string; seo: CmsSeo; updated_at: string | null }
export type PostType = 'blog' | 'news';
export interface CmsPostSummary {
    id: number;
    type: PostType;
    title: string;
    slug: string;
    excerpt: string | null;
    image_url: string | null;
    external_url: string | null;
    author_name: string | null;
    category: { name: string; slug: string } | null;
    is_featured: boolean;
    published_at: string | null;
}
export interface CmsPost extends CmsPostSummary { body: string | null; seo: CmsSeo }
export interface CmsNotice { id: number; title: string; slug: string; summary: string; is_pinned: boolean; published_at: string | null; body?: string }
export interface CmsPopup { id: number; title: string; body: string | null; image_url: string | null; button_text: string | null; button_url: string | null; key: string }
export interface CmsSlider { id: number; title: string; subtitle: string | null; image_url: string | null; button_text: string | null; button_url: string | null; new_tab: boolean }
export interface CmsTestimonial { id: number; name: string; role: string | null; quote: string; rating: number | null; image_url: string | null }
export interface CmsHome { sliders: CmsSlider[]; testimonials: CmsTestimonial[]; blog: CmsPostSummary[]; news: CmsPostSummary[] }
export interface FooterNotice { title: string; slug: string; is_pinned: boolean; published_at: string | null }
export interface GalleryItem { id: number; title: string; alt: string; url: string; width: number | null; height: number | null }
export interface FaqGroup { category: string | null; items: { id: number; question: string; answer: string }[] }

export interface SharedProps {
    appName: string;
    site: SiteSettings;
    menus: CmsMenus;
    /** Built-in info pages (about, safety, privacy, terms) replaced by an active CMS page. */
    cmsPages: string[];
    /** Latest notices for the footer (audience-aware, title + link only). */
    footerNotices?: FooterNotice[];
    currentUser: {
        id: number;
        displayName: string;
        username: string;
        avatarUrl: string | null;
        emailVerified: boolean;
        adultConfirmed: boolean;
        identityVerified: boolean;
        identityPending: boolean;
        /** Staff set a temporary password: the member must choose their own. */
        mustChangePassword: boolean;
    } | null;
    /** Set while staff view the portal as this member (read-only, time-limited). */
    impersonation?: { adminName: string; expiresAt: string } | null;
    [key: string]: unknown;
}

export type IdentityStatus = 'pending' | 'approved' | 'rejected';
export type IdentityDocumentType = 'citizenship' | 'national_id' | 'passport' | 'driving_licence';
export interface IdentityDetails {
    document_number: string;
    issuing_district: string | null;
    date_of_birth: string;
    father_name: string;
    mother_name: string;
    grandfather_name: string;
    spouse_name: string | null;
    emergency_contact_name: string;
    emergency_contact_relation: string;
    emergency_contact_phone: string;
}
export interface IdentityFile { id: number; kind: 'document_front' | 'document_back' | 'selfie'; url: string }
export interface IdentityCase {
    id: number;
    status: IdentityStatus;
    document_type: IdentityDocumentType;
    submitted_at: string;
    reviewed_at: string | null;
    rejection_reason: string | null;
    details: IdentityDetails;
    files: IdentityFile[];
}
export interface IdentityState {
    verified: boolean;
    verified_at: string | null;
    mobile: string | null;
    can_submit: boolean;
    latest: IdentityCase | null;
}

