import type { NavGroup, NavItem } from '@/types';

export type GroupVisibilityState = 'checked' | 'unchecked' | 'indeterminate';

/**
 * Normaliza el título de una sección del sidebar a una clave estable
 * compatible con la regla `^[a-z0-9:_-]+$` del backend.
 */
export function toSidebarSectionKey(title: string): string {
    const slug = title
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    return `section:${slug || 'general'}`;
}

function getItemKey(item: NavItem): string | null {
    return item.visibilityKey ?? null;
}

function getChildKeys(item: NavItem): string[] {
    if (!Array.isArray(item.items)) {
        return [];
    }

    return item.items
        .map((child) => getItemKey(child))
        .filter((key): key is string => Boolean(key));
}

/**
 * Devuelve el estado visual del checkbox de un grupo padre:
 * - 'unchecked' si la sección está oculta o todos sus hijos están ocultos
 * - 'checked' si el grupo y todos sus hijos están visibles
 * - 'indeterminate' si solo algunos hijos están visibles
 */
export function getGroupVisibilityState(
    item: NavItem,
    hiddenKeys: readonly string[],
): GroupVisibilityState {
    const hiddenSet = new Set(hiddenKeys);
    const groupKey = getItemKey(item);
    const childKeys = getChildKeys(item);

    if (groupKey && hiddenSet.has(groupKey)) {
        return 'unchecked';
    }

    if (childKeys.length === 0) {
        return 'checked';
    }

    const visibleChildrenCount = childKeys.filter(
        (key) => !hiddenSet.has(key),
    ).length;

    if (visibleChildrenCount === 0) {
        return 'unchecked';
    }

    if (visibleChildrenCount === childKeys.length) {
        return 'checked';
    }

    return 'indeterminate';
}

/**
 * Alterna la visibilidad de una opción principal o grupo completo del sidebar.
 * Si el grupo está completamente marcado ('checked'), oculta el grupo y sus hijos.
 * Si está desmarcado o indeterminado, vuelve a mostrar el grupo y todos sus hijos.
 */
export function toggleItemVisibility(
    item: NavItem,
    hiddenKeys: readonly string[],
): string[] {
    const nextHidden = new Set(hiddenKeys);
    const itemKey = getItemKey(item);

    if (Array.isArray(item.items)) {
        const currentState = getGroupVisibilityState(item, hiddenKeys);
        const childKeys = getChildKeys(item);

        if (currentState === 'checked') {
            if (itemKey) {
                nextHidden.add(itemKey);
            }

            for (const childKey of childKeys) {
                nextHidden.add(childKey);
            }
        } else {
            if (itemKey) {
                nextHidden.delete(itemKey);
            }

            for (const childKey of childKeys) {
                nextHidden.delete(childKey);
            }
        }

        return Array.from(nextHidden).sort();
    }

    if (itemKey) {
        if (nextHidden.has(itemKey)) {
            nextHidden.delete(itemKey);
        } else {
            nextHidden.add(itemKey);
        }
    }

    return Array.from(nextHidden).sort();
}

/**
 * Alterna la visibilidad de una subopción dentro de una sección.
 * Mantiene coherente el estado del grupo padre:
 * - Si queda al menos 1 hijo visible, asegura que la clave del padre no esté oculta.
 * - Si todos los hijos quedan ocultos, marca también la clave del padre como oculta.
 */
export function toggleChildVisibility(
    parent: NavItem,
    child: NavItem,
    hiddenKeys: readonly string[],
): string[] {
    const nextHidden = new Set(hiddenKeys);
    const parentKey = getItemKey(parent);
    const childKey = getItemKey(child);

    if (!childKey) {
        return Array.from(nextHidden).sort();
    }

    if (nextHidden.has(childKey)) {
        nextHidden.delete(childKey);
    } else {
        nextHidden.add(childKey);
    }

    if (parentKey) {
        const childKeys = getChildKeys(parent);
        const visibleCount = childKeys.filter(
            (key) => !nextHidden.has(key),
        ).length;

        if (visibleCount === 0) {
            nextHidden.add(parentKey);
        } else {
            nextHidden.delete(parentKey);
        }
    }

    return Array.from(nextHidden).sort();
}

/**
 * Filtra las opciones visibles del sidebar en modo normal y las mantiene
 * todas visibles cuando el superusuario está en modo edición.
 */
export function filterVisibleNavItems(
    items: NavItem[],
    hiddenKeys: readonly string[],
    isEditing: boolean,
): NavItem[] {
    if (isEditing) {
        return items;
    }

    const hiddenSet = new Set(hiddenKeys);

    if (hiddenSet.size === 0) {
        return items;
    }

    const visibleItems: NavItem[] = [];

    for (const item of items) {
        if (item.alwaysVisible) {
            visibleItems.push(item);
            continue;
        }

        const itemKey = getItemKey(item);

        if (itemKey && hiddenSet.has(itemKey)) {
            continue;
        }

        if (Array.isArray(item.items)) {
            const visibleChildren = item.items.filter((child) => {
                if (child.alwaysVisible) {
                    return true;
                }

                const childKey = getItemKey(child);

                return !childKey || !hiddenSet.has(childKey);
            });

            if (visibleChildren.length === 0) {
                continue;
            }

            visibleItems.push({
                ...item,
                items: visibleChildren,
            });

            continue;
        }

        visibleItems.push(item);
    }

    return visibleItems;
}

/**
 * Recorre los grupos y subelementos del menú y devuelve todas las claves
 * `visibilityKey` únicas editables (omitiendo ítems marcados como `alwaysVisible`).
 */
export function collectNavGroupVisibilityKeys(
    groups: readonly NavGroup[],
): string[] {
    const keys = new Set<string>();

    for (const group of groups) {
        for (const item of group.items) {
            if (!item.alwaysVisible && item.visibilityKey) {
                keys.add(item.visibilityKey);
            }

            if (Array.isArray(item.items)) {
                for (const child of item.items) {
                    if (!child.alwaysVisible && child.visibilityKey) {
                        keys.add(child.visibilityKey);
                    }
                }
            }
        }
    }

    return Array.from(keys);
}

/**
 * Filtra los grupos visibles del sidebar en modo normal y los mantiene
 * todos visibles cuando el superusuario está en modo edición.
 */
export function filterVisibleNavGroups(
    groups: NavGroup[],
    hiddenKeys: readonly string[],
    isEditing: boolean,
): NavGroup[] {
    if (isEditing) {
        return groups;
    }

    const visibleGroups: NavGroup[] = [];

    for (const group of groups) {
        const visibleItems = filterVisibleNavItems(
            group.items,
            hiddenKeys,
            false,
        );

        if (visibleItems.length === 0) {
            continue;
        }

        visibleGroups.push({
            ...group,
            items: visibleItems,
        });
    }

    return visibleGroups;
}
