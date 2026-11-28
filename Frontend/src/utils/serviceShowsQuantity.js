export function serviceShowsQuantity(inventory) {
  if (!inventory || typeof inventory !== 'object') return true;
  if (Object.prototype.hasOwnProperty.call(inventory, 'show_quantity')) {
    return inventory.show_quantity !== false;
  }
  if (Object.prototype.hasOwnProperty.call(inventory, 'showQuantity')) {
    return inventory.showQuantity !== false;
  }
  return true;
}
