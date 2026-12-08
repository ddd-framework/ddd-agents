/**
 * One layer at a time on a phone: a sheet or the canvas. Each open layer registers how it closes; opening another
 * closes the one before. The registry is per page (every chat of the page shares the one screen).
 */
interface OpenPhoneLayer {
  readonly close: () => void;
}

let openPhoneLayers: OpenPhoneLayer[] = [];

/**
 * Registers an open layer and closes every other open one. Answers the release: call it when the layer closes by
 * itself (a release of a layer that was already closed by another does nothing).
 */
export const claimAgentPhoneLayer = (close: () => void): (() => void) => {
  const layer: OpenPhoneLayer = { close };
  const layersToClose = openPhoneLayers;
  openPhoneLayers = [layer];
  for (const otherLayer of layersToClose) otherLayer.close();
  return () => {
    openPhoneLayers = openPhoneLayers.filter((openLayer) => openLayer !== layer);
  };
};

/** Closes every open layer (the canvas opening closes an open sheet). */
export const closeAgentPhoneLayers = (): void => {
  const layersToClose = openPhoneLayers;
  openPhoneLayers = [];
  for (const layer of layersToClose) layer.close();
};

/** How many layers are open (for specs and a host's own check). */
export const countOpenAgentPhoneLayers = (): number => openPhoneLayers.length;
