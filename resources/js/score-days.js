// Keep only the last two departed days in this tab. A token lets the server
// omit unchanged sections after checking fresh rows. No cached scores are
// shown before that response. Missing assets or expired tokens use full HTML.
const boards = new WeakMap();

export const scoreDays = {
    token(board, day) {
        return boards.get(board)?.get(day)?.token ?? null;
    },

    restore(board, next) {
        const day = board.dataset.boardDay;
        if (!day || day === next.dataset.boardDay) return !next.querySelector('[data-reuse-section]');

        const days = boards.get(board) ?? new Map();
        boards.set(board, days);
        const saved = days.get(next.dataset.boardDay);
        days.delete(next.dataset.boardDay);
        for (const marker of next.querySelectorAll('[data-reuse-section]')) {
            const section = saved?.groups.get(marker.dataset.reuseSection);
            if (!section) return false;
            marker.replaceWith(section);
        }

        // Inert copies cannot load images, retain listeners or hold the live tree.
        const groups = new Map();
        const inert = board.ownerDocument.createElement('template').content.ownerDocument;
        if (board.querySelectorAll('.score-match').length <= 2000) {
            for (const section of board.querySelectorAll('[data-section-version]')) {
                groups.set(section.dataset.sectionVersion, inert.importNode(section, true));
            }
        }
        if (groups.size) days.set(day, { token: board.dataset.boardToken, groups });
        while (days.size > 2) days.delete(days.keys().next().value);
        return true;
    },
};
