# Frontend Components

Status: Phase 8 adds the public website and full user portal (below). Phase 6 added an original user chat surface in Vue 3 + TypeScript + Inertia 3 + Tailwind 4. No consultancy frontend code has been copied; reuse still follows `reuse-register.md`.

## Phase 8 — public website and user portal
| Path | Responsibility |
|---|---|
| `resources/js/app.ts` | Inertia entry; lazy per-page chunks |
| `resources/js/services/api.ts` | Same-origin JSON client: CSRF (cookie or meta), `{data}` envelope, `ApiError` with code and field errors, session-lost hook |
| `resources/js/types/domain.ts` | API resource types |
| `resources/js/utils/{format,navigation}.ts` | Dates (UTC → local), paisa ↔ NPR, labels; safe same-origin redirects |
| `resources/js/composables/{useResource,useForm,useCatalog,useToast,useActivityLifecycle}.ts` | Loading/error/not-found state, submit state with field errors, cached catalogs, toasts, publish/cancel/complete |
| `resources/js/components/ui/*` | Avatar, StatusBadge, PageHeader, StateBlock, FormField, AlertBox, Modal, ConfirmDialog, Pagination, Toaster, LocationSelect, ChipPicker, MatchPanel, BrandMark, InfoPage, AuthCard, PasswordInput |
| `resources/js/components/activity/*` | ActivityCard, ActivityForm (diff PATCH, lock-aware), ItineraryEditor, RequestQueue, MemberRoster |
| `resources/js/components/ride/*` | RideForm (stops, route lock), RouteTimeline |
| `resources/js/components/profile/*` | ProfileDetailsForm, PreferencesForm, AvailabilityEditor, PrivacyForm, SettingsNav, ReauthDialog |
| `resources/js/components/safety/*`, `social/PersonCard.vue` | Report (exactly one target) and review dialogs; person card |
| `resources/js/layouts/{PublicLayout,UserLayout}.vue` | Public header/footer; portal sidebar, notifications, user menu, expired-session redirect |
| `resources/js/pages/public/**` | Home, About, Safety, Privacy, Terms; auth: Login, Register, ForgotPassword, ResetPassword, MfaChallenge, VerifyEmail, LinkStatus |
| `resources/js/pages/user/**` | Onboarding, Dashboard, activity/*, ride/*, social/*, expense/Index, Requests, Notifications, safety/Reports, settings/* |
| `app/Http/Middleware/PortalPageAccess.php` | `page:*` browser redirects (the API still enforces access) |
| `app/Http/Controllers/Web/PortalPageController.php` | Renders the route's component with integer route ids |

## Implemented user components (Phase 6)
| Path | Responsibility |
|---|---|
| `resources/js/pages/chat/Index.vue` | Inertia page composition and responsive user chat layout |
| `resources/js/layouts/UserLayout.vue` | User portal shell |
| `resources/js/components/chat/ConversationList.vue` | Conversations and unread counts |
| `resources/js/components/chat/MessageList.vue` | Safe plain-text rendering and own-message removal |
| `resources/js/components/chat/MessageComposer.vue` | Keyboard-friendly message entry |
| `resources/js/services/chatService.ts` | Typed same-origin API calls, CSRF, idempotent send retry |
| `resources/js/services/chatRealtime.ts` | Reverb/Echo private user-channel client |
| `resources/js/composables/useChat.ts` | Conversation state, reconnect catch-up and polling fallback |
| `resources/js/components/notifications/NotificationCenter.vue` | User notification feed, unread count, mark-read and message deep links |
| `resources/js/services/notificationService.ts` | Typed notification list/read API calls |

Icons use the official `@remixicon/vue` package. Tailwind utility classes provide page styling; the backend API remains the authorization boundary.

## Candidates — consultancy-admin (`/var/www/html/Frontend/consultancy-admin`, Vue 3.5, Vuetify 4, vue-router 5, Pinia)
| Area | Source | Plan for `sathi_connect-admin` |
|---|---|---|
| Shell/navigation | `src/core/components/{VerticalNavLayout,VerticalNav,VerticalNavGroup,VerticalNavLink,TopNavbar}`, `src/navigation/{index,permissionFilter}.ts` | Reuse after licence check; menu rebuilt from the blueprint §26 admin pages; permission filter driven by `/auth/me` permissions |
| Layouts | `src/layouts/{DefaultLayout,AuthLayout}.vue`, `layouts/components/{UserProfile,NavBarNotifications,Footer}` | Reuse; remove branding/consultancy menus |
| Auth | `components/auth/AdminAuthShell.vue` | Reuse UI only; rewire to session + CSRF (no Bearer) |
| Tables/filters | `SearchFilterPanel.vue`, `SkeletonTableLoader.vue` | Reuse for users/activities/reports lists |
| Forms/feedback | `ValidationError.vue`, `AppDatePicker.vue`, `AppLoadingIndicator.vue`, confirm dialog (`vue3-confirm-dialog-box`), toasts (`vue3-notification`) | Reuse |
| Profile/security | `components/profile/ProfileActiveSessionsCard.vue` | Evaluate for Admin Settings |

## Candidates — consultancy-web (`resources/ts`, Inertia + Vuetify 3 + Tailwind 4)
| Area | Source | Plan |
|---|---|---|
| Auth/profile UI | `components/{OtpInput,PasswordCheckList,ValidationError,SkeletonLoader,AppDatePicker}.vue`, `UseToast.ts` | Reuse for login, MFA challenge, password pages |
| Layout | `layouts/AppLayout.vue` | Base for Public/User layouts; new SathiConnect identity (teal/forest accent) |

New SathiConnect-specific components (activity card, route timeline, match explanation panel, chat list and bubbles) will be original work.
