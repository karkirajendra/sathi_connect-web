import { api, getData, postData, PUBLIC } from './api';
import type { CmsHome, CmsNotice, CmsPage, CmsPopup, CmsPost, FaqGroup, GalleryItem, PostType } from '../types/domain';

/** Public website content (server returns only active, published, audience-appropriate items). */
const CMS = `${PUBLIC}/cms`;

export const cms = {
    path: CMS,
    home: () => getData<CmsHome>(`${CMS}/home`),
    page: (slug: string) => getData<CmsPage>(`${CMS}/pages/${encodeURIComponent(slug)}`),
    post: (type: PostType, slug: string) => getData<CmsPost>(`${CMS}/posts/${type}/${encodeURIComponent(slug)}`),
    blogCategories: () => getData<{ name: string; slug: string }[]>(`${CMS}/blog-categories`),
    faqs: () => getData<FaqGroup[]>(`${CMS}/faqs`),
    gallery: (page = 1, perPage = 24) => api.get<{ data: GalleryItem[]; meta: { current_page: number; last_page: number; total: number } }>(`${CMS}/gallery`, { page, per_page: perPage }),
    notice: (slug: string) => getData<CmsNotice>(`${CMS}/notices/${encodeURIComponent(slug)}`),
    popups: () => getData<CmsPopup[]>(`${CMS}/popups`),
    enquire: (body: Record<string, string>) => postData<{ received: boolean }>(`${CMS}/enquiries`, body),
};

/** Same-site paths go through Inertia; https links open as normal anchors. */
export const isInternalHref = (href: string | null | undefined): boolean => !!href && href.startsWith('/') && !href.startsWith('//');

/** Last path segment of the current URL (slug pages rendered by the generic page controller). */
export function pathSlug(): string {
    return decodeURIComponent(window.location.pathname.replace(/\/+$/, '').split('/').pop() ?? '');
}
