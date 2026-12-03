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

export interface RideStop { id: number; position: number; estimated_at: string; location: Location }

export interface Viewer {
    role: 'host' | 'participant' | null;
    membership: 'active' | 'left' | 'removed' | null;
    request: { id: number; status: JoinRequestStatus } | null;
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
        stops: RideStop[];
    } | null;
    published_at: string | null;
    cancelled_at: string | null;
    completed_at: string | null;
    viewer: Viewer | null;
    match?: Match;
    route_match?: { pickup_ride_stop_id: number; dropoff_ride_stop_id: number; estimated_pickup_at: string; reason: string };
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
}

export interface MfaStatus { enabled: boolean; confirmed_at: string | null; mandatory: boolean; recovery_codes_remaining: number }
export interface MfaEnrollment { secret: string; otpauth_url: string; qr_svg: string }

export interface SharedProps {
    appName: string;
    currentUser: {
        id: number;
        displayName: string;
        username: string;
        avatarUrl: string | null;
        emailVerified: boolean;
        adultConfirmed: boolean;
    } | null;
    [key: string]: unknown;
}
