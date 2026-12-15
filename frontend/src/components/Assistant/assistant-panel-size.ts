export type PanelSize = 'sm' | 'md' | 'lg';

const SIZE_KEY = 'chunknorris.assistant.panelSize';

export const SIZE_OPTS: Array<{ id: PanelSize; label: string; title: string }> = [
  { id: 'sm', label: 'S', title: 'Petit panneau' },
  { id: 'md', label: 'M', title: 'Demi-écran' },
  { id: 'lg', label: 'L', title: 'Quasi plein écran' },
];

export function readPanelSize(): PanelSize {
  try {
    const value = localStorage.getItem(SIZE_KEY);
    if (value === 'sm' || value === 'md' || value === 'lg') return value;
  } catch {
    /* ignore */
  }
  return 'md';
}

export function persistPanelSize(next: PanelSize) {
  try {
    localStorage.setItem(SIZE_KEY, next);
  } catch {
    /* ignore */
  }
}
