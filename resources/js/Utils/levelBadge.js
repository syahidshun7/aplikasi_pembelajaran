const BADGE_IMAGES = {
    pemula: '/images/badges/pemula.svg',
    advance: '/images/badges/advance.svg',
    mahir: '/images/badges/mahir.svg',
    ahli: '/images/badges/ahli.svg',
    legenda: '/images/badges/legenda.svg',
};

export const badgeImageFor = (badge) => BADGE_IMAGES[badge?.key] || null;
