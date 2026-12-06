// Keep only the last two departed days in this tab. A token lets the server
// omit unchanged sections after checking fresh rows. No cached scores are
// shown before that response. Missing assets or expired tokens use full HTML.
const boards = new WeakMap();

function element(parent, tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    parent.append(node);
    return node;
}

function addCrest(team, name, logo) {
    const crest = document.createElement('span');
    crest.className = 'score-crest';
    crest.setAttribute('aria-hidden', 'true');
    element(crest, 'small', null, (Array.from(name)[0] ?? '').toUpperCase());
    if (logo) {
        const image = element(crest, 'img');
        image.alt = '';
        image.loading = 'lazy';
        // Attribute handlers survive the inert copies used when returning to a day.
        image.setAttribute('onload', 'this.previousElementSibling.hidden = true');
        image.setAttribute('onerror', 'this.hidden = true');
        image.src = logo;
    }
    team.prepend(crest);
}

// Mirror the full server row using DOM properties, never HTML from team data.
// Keep the original match anchor intact for keyboard focus and canonical URLs.
function showRow(row, [id, clock, notice, home, away], saved) {
    const parts = document.createDocumentFragment();
    const star = element(parts, 'button', 'score-star');
    star.type = 'button';
    star.dataset.match = id;
    star.setAttribute('aria-pressed', String(saved.has(id)));
    star.setAttribute('aria-label', 'Favorit: ' + home[0] + ' — ' + away[0]);
    const time = element(parts, 'div', 'score-clock');
    if (row.dataset.status === 'uzivo') element(time, 'i', 'score-live-dot').setAttribute('aria-hidden', 'true');
    element(time, 'span', null, clock);
    if (notice) element(time, 'small', null, notice);
    const teams = element(parts, 'div', 'score-teams');
    for (const [name, slug, logo] of [home, away]) {
        const team = element(teams, 'div', 'score-team');
        addCrest(team, name, logo);
        const label = element(team, slug ? 'a' : 'span', null, name);
        if (slug) label.setAttribute('href', '/tim/' + slug);
    }
    row.prepend(parts);
    delete row.dataset.details;
}

export const scoreDays = {
    expand(league, filter, saved) {
        if (filter === 'favoriti' && !saved.size) return;
        for (const team of league.querySelectorAll('[data-crest]')) {
            const row = team.closest('.score-match');
            if (filter === 'favoriti' ? !saved.has(Number(row.querySelector('.score-star').dataset.match))
                : filter !== 'sve' && filter !== row.dataset.status) continue;
            addCrest(team, team.lastElementChild.textContent, team.dataset.crest);
            delete team.dataset.crest;
        }
        for (const row of league.querySelectorAll('[data-details]')) {
            if (filter !== 'sve' && filter !== 'favoriti' && filter !== row.dataset.status) continue;
            const details = JSON.parse(row.dataset.details);
            if (filter !== 'favoriti' || saved.has(details[0])) showRow(row, details, saved);
        }
    },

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
