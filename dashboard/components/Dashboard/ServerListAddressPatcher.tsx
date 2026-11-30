import React, { useEffect, useState } from 'react';
import { listServerSrvs, ServerListSrvEntry } from '../api';

const ServerListAddressPatcher: React.FC = () => {
    const [servers, setServers] = useState<Record<string, ServerListSrvEntry> | null>(null);

    useEffect(() => {
        let cancelled = false;
        listServerSrvs()
            .then((res) => {
                if (!cancelled && res.configured && res.servers) {
                    setServers(res.servers);
                }
            })
            .catch(() => {
                // Silent if unconfigured or user has no SRV servers.
            });

        return () => {
            cancelled = true;
        };
    }, []);

    useEffect(() => {
        if (!servers || Object.keys(servers).length === 0) {
            return;
        }

        const patchedNodes = new Map<HTMLElement, { original: string; originalTitle: string }>();

        const patchRows = () => {
            const links = document.querySelectorAll<HTMLAnchorElement>('a[href*="/server/"]');
            links.forEach((link) => {
                const match = link.getAttribute('href')?.match(/\/server\/([^/?#]+)/);
                if (!match) return;
                const identifier = match[1];
                const entry = servers[identifier];
                if (!entry || !entry.join_address || !entry.raw_addresses?.length) return;

                const rawSet = new Set(entry.raw_addresses.map((v) => v.trim()));
                const leafNodes = link.querySelectorAll<HTMLElement>('p, span, code, div');
                leafNodes.forEach((el) => {
                    if (el.children.length > 0) return;
                    if (el.dataset.cfsrvPatched === '1') {
                        if (el.textContent !== entry.join_address) {
                            el.textContent = entry.join_address;
                        }
                        return;
                    }

                    const text = (el.textContent || '').trim();
                    if (!rawSet.has(text)) return;

                    patchedNodes.set(el, {
                        original: el.textContent || text,
                        originalTitle: el.getAttribute('title') || '',
                    });

                    el.dataset.cfsrvPatched = '1';
                    el.textContent = entry.join_address;
                    el.setAttribute('title', `Primary SRV Join Address (Fallback: ${text})`);
                });
            });
        };

        patchRows();

        const observer = new MutationObserver(() => {
            patchRows();
        });
        observer.observe(document.body, { childList: true, subtree: true });

        return () => {
            observer.disconnect();
            patchedNodes.forEach((saved, el) => {
                delete el.dataset.cfsrvPatched;
                if (el.isConnected) {
                    el.textContent = saved.original;
                    if (saved.originalTitle) {
                        el.setAttribute('title', saved.originalTitle);
                    } else {
                        el.removeAttribute('title');
                    }
                }
            });
            patchedNodes.clear();
        };
    }, [servers]);

    return null;
};

export default ServerListAddressPatcher;
