// کاتالوگ سلسله‌مراتبی دسترسی‌ها (از GET /api/roles → permission_modules).
// ماژول یا آیتمی که feature آن برای کلینیک خریداری نشده، در صفحهٔ نقش‌ها نمایش داده نمی‌شود.

const FEATURE_ALIASES = {
  appointments: "booking",
  appointment: "booking",
  time: "booking",
  Vaghtdahi: "booking",
  shop: "online_store",
  store: "online_store",
};

function enabledFeatureSet(enabledFeatures) {
  if (!Array.isArray(enabledFeatures)) return null;
  return new Set(enabledFeatures.map(feature => FEATURE_ALIASES[feature] || feature));
}

function filterItems(items, enabled) {
  return (items || []).flatMap(item => {
    if (item.feature && enabled && !enabled.has(item.feature)) return [];
    if (item.type === "section") {
      const children = filterItems(item.items, enabled);
      return children.length ? [{ ...item, items: children }] : [];
    }
    return [item];
  });
}

export function filterRolePermissionModules(modules, enabledFeatures) {
  const enabled = enabledFeatureSet(enabledFeatures);
  return (modules || []).flatMap(module => {
    if (module.feature && enabled && !enabled.has(module.feature)) return [];
    const items = filterItems(module.items, enabled);
    if (!module.permission && !items.length) return [];
    return [{ ...module, items }];
  });
}

export function itemPermissionNames(item) {
  switch (item.type) {
    case "toggle": return [item.name];
    case "level": return [item.view, item.edit];
    case "choice": return [...new Set((item.options || []).flatMap(option => option.permissions || []))];
    case "section": return [...(item.requires ? [item.requires] : []), ...(item.items || []).flatMap(itemPermissionNames)];
    default: return [];
  }
}

export function modulePermissionNames(module) {
  return [...new Set([...(module.permission ? [module.permission] : []), ...(module.items || []).flatMap(itemPermissionNames)])];
}

export function levelItems(items) {
  return (items || []).flatMap(item => item.type === "level" ? [item] : item.type === "section" ? levelItems(item.items) : []);
}

export function replaceVisiblePermissions(currentPermissions, visibleNames, nextVisibleNames) {
  const visible = new Set(visibleNames);
  const hidden = (currentPermissions || []).filter(name => !visible.has(name));
  return [...new Set([...hidden, ...(nextVisibleNames || [])])];
}
