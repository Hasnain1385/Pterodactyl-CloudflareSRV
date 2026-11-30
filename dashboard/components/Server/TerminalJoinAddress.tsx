import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCheck, faCopy, faGlobe, faPen } from '@fortawesome/free-solid-svg-icons';
import { ServerContext } from '@/state/server';
import { copyToClipboard, getServerSrv, SrvStatusResponse } from '../api';

const TerminalJoinAddress: React.FC = () => {
    const serverId = ServerContext.useStoreState((state) => state.server.data?.id);
    const [data, setData] = useState<SrvStatusResponse | null>(null);
    const [copied, setCopied] = useState<boolean>(false);

    useEffect(() => {
        if (!serverId) return;
        let cancelled = false;

        getServerSrv(serverId)
            .then((res) => {
                if (!cancelled) setData(res);
            })
            .catch(() => {
                // Keep console clean if extension isn't configured yet.
            });

        return () => {
            cancelled = true;
        };
    }, [serverId]);

    // Inject the SRV join address directly into Pterodactyl's native Address field on the Console page.
    useEffect(() => {
        if (!data || !data.configured || !data.eligible || !data.join_address) {
            return;
        }

        const joinAddress = data.join_address;
        const targets = new Set<string>(
            [data.fallback_address, ...(data.raw_addresses || [])]
                .map((v) => (v || '').trim())
                .filter((v) => v.length > 0 && v !== joinAddress)
        );

        if (targets.size === 0) {
            return;
        }

        const patchedNodes = new Map<HTMLElement, { original: string; originalTitle: string }>();

        const handlePatchedClick = (event: Event) => {
            const targetEl = event.currentTarget as HTMLElement | null;
            if (!targetEl || targetEl.dataset.cfsrvPatched !== '1') return;

            event.preventDefault();
            event.stopPropagation();

            copyToClipboard(joinAddress).then((ok) => {
                if (!ok) return;
                const prevText = targetEl.textContent;
                targetEl.textContent = `${joinAddress} (Copied)`;
                window.setTimeout(() => {
                    if (targetEl.isConnected && targetEl.dataset.cfsrvPatched === '1') {
                        targetEl.textContent = prevText || joinAddress;
                    }
                }, 1400);
            });
        };

        const patchNativeAddress = () => {
            const candidates = document.querySelectorAll<HTMLElement>('code, span, p, div');
            candidates.forEach((el) => {
                if (el.closest('[data-cfsrv-root]')) return;
                if (el.children.length > 0) return;

                if (el.dataset.cfsrvPatched === '1') {
                    if (el.textContent !== joinAddress && !el.textContent?.endsWith('(Copied)')) {
                        el.textContent = joinAddress;
                    }
                    return;
                }

                const text = (el.textContent || '').trim();
                if (!targets.has(text)) return;

                patchedNodes.set(el, {
                    original: el.textContent || text,
                    originalTitle: el.getAttribute('title') || '',
                });

                el.dataset.cfsrvPatched = '1';
                el.textContent = joinAddress;
                el.setAttribute('title', `Primary SRV Join Address (Fallback: ${text})`);
                el.style.cursor = 'pointer';
                el.addEventListener('click', handlePatchedClick, true);
            });
        };

        patchNativeAddress();

        const observer = new MutationObserver(() => {
            patchNativeAddress();
        });
        observer.observe(document.body, { childList: true, subtree: true });

        return () => {
            observer.disconnect();
            patchedNodes.forEach((saved, el) => {
                el.removeEventListener('click', handlePatchedClick, true);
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
    }, [data]);

    if (!data || !data.configured || !data.eligible || !data.join_address) {
        return null;
    }

    const handleCopy = async () => {
        if (!data.join_address) return;
        const ok = await copyToClipboard(data.join_address);
        if (ok) {
            setCopied(true);
            window.setTimeout(() => setCopied(false), 1600);
        }
    };

    return (
        <div className={'cfsrv-card'} data-cfsrv-root={'terminal'}>
            <div className={'cfsrv-header'}>
                <div className={'cfsrv-title'}>
                    <FontAwesomeIcon icon={faGlobe} />
                    <span>Join Address</span>
                </div>
                <span className={'cfsrv-badge cfsrv-badge--primary'}>Primary</span>
            </div>

            <div
                role={'button'}
                tabIndex={0}
                className={'cfsrv-address-box'}
                title={'Click to copy join address'}
                onClick={handleCopy}
                onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        handleCopy();
                    }
                }}
            >
                <span className={'cfsrv-address-text'}>{data.join_address}</span>
                <FontAwesomeIcon icon={copied ? faCheck : faCopy} className={copied ? 'text-green-400' : 'text-neutral-400'} />
            </div>

            <div className={'cfsrv-submeta'}>
                <span>
                    {data.fallback_address ? `Fallback: ${data.fallback_address}` : 'SRV Active'}
                </span>
                {data.can_edit && serverId && (
                    <Link to={`/server/${serverId}/domain`} className={'cfsrv-link'}>
                        <FontAwesomeIcon icon={faPen} /> Customize
                    </Link>
                )}
            </div>
        </div>
    );
};

export default TerminalJoinAddress;
