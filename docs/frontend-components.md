# Frontend Components

Status: inventory only (Phase 0). No frontend code has been written or copied yet. Copying any of it is gated on the permission items in `reuse-register.md`.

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
