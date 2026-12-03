import { ref, type Ref } from 'vue';
import { api, PUBLIC, type Paginated } from '../services/api';
import type { Category, Interest, Location } from '../types/domain';

// Public catalogs change rarely: load each once per page session and share it.
const categories = ref<Category[]>([]);
const interests = ref<Interest[]>([]);
const locations = ref<Location[]>([]);
const pending = new Map<string, Promise<void>>();

function once(key: string, loader: () => Promise<void>): Promise<void> {
    if (!pending.has(key)) {
        pending.set(key, loader().catch((error) => {
            pending.delete(key); // allow a retry after a failure
            throw error;
        }));
    }

    return pending.get(key)!;
}

async function loadAllLocations(): Promise<void> {
    const all: Location[] = [];
    for (let page = 1; page <= 20; page++) {
        const result = await api.get<Paginated<Location>>(`${PUBLIC}/catalog/locations`, { page, per_page: 50 });
        all.push(...result.data);
        if (!result.meta || page >= result.meta.last_page) break;
    }
    locations.value = all;
}

export function useCatalog(): {
    categories: Ref<Category[]>;
    interests: Ref<Interest[]>;
    locations: Ref<Location[]>;
    load: (...which: ('categories' | 'interests' | 'locations')[]) => Promise<void>;
} {
    const load = async (...which: ('categories' | 'interests' | 'locations')[]) => {
        const wanted = which.length ? which : (['categories', 'interests', 'locations'] as const);
        await Promise.all(wanted.map((name) => {
            if (name === 'categories') {
                return once(name, async () => { categories.value = (await api.get<{ data: Category[] }>(`${PUBLIC}/catalog/categories`)).data; });
            }
            if (name === 'interests') {
                return once(name, async () => { interests.value = (await api.get<{ data: Interest[] }>(`${PUBLIC}/catalog/interests`)).data; });
            }

            return once(name, loadAllLocations);
        }));
    };

    return { categories, interests, locations, load };
}
