# Frontend Components

Status: Phase 6 includes an original user chat surface in Vue 3 + TypeScript + Inertia 3 + Tailwind 4. No consultancy frontend code has been copied; reuse still follows `reuse-register.md`.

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
