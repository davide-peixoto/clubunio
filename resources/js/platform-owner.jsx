import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { startPlatformApplication } from './platform-app.jsx';

function OwnerDashboard({ cards, attention, labels }) {
    useEffect(() => {
        const fallback = document.querySelector('[data-owner-fallback]');
        fallback?.querySelector('[id="owner-attention"]')?.removeAttribute('id');
        fallback?.setAttribute('hidden', '');
    }, []);
    const [query, setQuery] = useState('');
    const rows = attention.filter(row => row.name.toLocaleLowerCase().includes(query.toLocaleLowerCase()));
    return <><div className="owner-kpis">{cards.map(card => <article className="owner-card" key={card.key}>
        <span>{card.label}</span><strong>{card.href ? <a href={card.href}>{card.value}</a> : card.value}</strong>
    </article>)}</div><section id="owner-attention" className="platform-section"><h2>{labels.attention}</h2>
        <label className="owner-filter">{labels.search}<input type="search" value={query} onChange={event => setQuery(event.target.value)} /></label>
        <div className="owner-evidence" aria-live="polite">{rows.length ? rows.map(row => <article className="owner-card" key={row.id}>
            <a href={row.href}>{row.name}</a><p>{row.total} {labels.events}</p></article>) : <p>{labels.empty}</p>}</div>
    </section></>;
}

const platformStarted = startPlatformApplication();
if (!platformStarted) import('./platform-workspace.mjs');
for (const node of platformStarted ? [] : document.querySelectorAll('[data-owner-dashboard]')) {
    try {
        const props = JSON.parse(node.dataset.props);
        createRoot(node).render(<OwnerDashboard {...props} />);
    } catch { /* The server-rendered dashboard remains usable. */ }
}
