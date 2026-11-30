import React, { useCallback, useEffect, useRef, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCheck, faCopy, faGlobe, faSpinner, faUndo } from '@fortawesome/free-solid-svg-icons';
import { ServerContext } from '@/state/server';
import { copyToClipboard, extractApiError, getServerSrv, resetServerSrv, SrvStatusResponse, updateServerSrv } from '../api';

const SUBDOMAIN_PATTERN = /^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/;

interface NetworkSrvManagerProps {
    embeddedInRoute?: boolean;
    showEmptyState?: boolean;
}

const NetworkSrvManager: React.FC<NetworkSrvManagerProps> = ({
    embeddedInRoute = false,
    showEmptyState = false,
}) => {
    const serverId = ServerContext.useStoreState((state) => state.server.data?.id);
    const rootRef = useRef<HTMLDivElement | null>(null);
    const [data, setData] = useState<SrvStatusResponse | null>(null);
    const [loading, setLoading] = useState<boolean>(true);
    const [saving, setSaving] = useState<boolean>(false);
    const [copied, setCopied] = useState<boolean>(false);
    const [copiedFallback, setCopiedFallback] = useState<boolean>(false);
    const [subdomain, setSubdomain] = useState<string>('');
    const [error, setError] = useState<string | null>(null);
    const [success, setSuccess] = useState<string | null>(null);

    const loadStatus = useCallback(async () => {
        if (!serverId) return;
        setLoading(true);
        try {
            const res = await getServerSrv(serverId);
            setData(res);
            setSubdomain(res.subdomain || '');
            setError(null);
        } catch (err) {
            setError(extractApiError(err));
        } finally {
            setLoading(false);
        }
    }, [serverId]);

    useEffect(() => {
        loadStatus();
    }, [loadStatus]);

    // When rendered inside Network -> Allocations, demote the native allocation's "Primary" badge to "Fallback"
    // so the Cloudflare SRV row clearly stands out as the Primary allocation.
    useEffect(() => {
        if (embeddedInRoute || !data || !data.configured || !data.eligible || !data.join_address) {
            return;
        }

        const rootEl = rootRef.current;
        const parentEl = rootEl?.parentElement;
        if (!parentEl) return;

        const demoted = new Map<HTMLElement, { text: string; bg: string; color: string; border: string }>();

        const demoteNativePrimaryBadges = () => {
            const children = Array.from(parentEl.children);
            const rootIdx = rootEl ? children.indexOf(rootEl) : -1;
            const siblingScopes = rootIdx >= 0 ? children.slice(rootIdx + 1) : children;

            siblingScopes.forEach((scope) => {
                if (scope.contains(rootEl)) return;
                const nodes = scope.querySelectorAll<HTMLElement>('span, div, p');
                nodes.forEach((el) => {
                    if (el.closest('[data-cfsrv-root]')) return;
                    if (el.children.length > 0) return;

                    if (el.dataset.cfsrvDemoted === '1') return;

                    const text = (el.textContent || '').trim();
                    if (text.toLowerCase() !== 'primary') return;

                    demoted.set(el, {
                        text: el.textContent || text,
                        bg: el.style.backgroundColor,
                        color: el.style.color,
                        border: el.style.borderColor,
                    });

                    el.dataset.cfsrvDemoted = '1';
                    el.textContent = 'Fallback';
                    el.style.backgroundColor = 'rgba(71, 85, 105, 0.35)';
                    el.style.color = '#cbd5e1';
                    el.style.borderColor = 'rgba(100, 116, 139, 0.45)';
                    el.setAttribute('title', 'Secondary fallback allocation behind Primary Cloudflare SRV');
                });
            });
        };

        demoteNativePrimaryBadges();

        const observer = new MutationObserver(() => {
            demoteNativePrimaryBadges();
        });
        observer.observe(parentEl, { childList: true, subtree: true });

        return () => {
            observer.disconnect();
            demoted.forEach((saved, el) => {
                delete el.dataset.cfsrvDemoted;
                if (el.isConnected) {
                    el.textContent = saved.text;
                    el.style.backgroundColor = saved.bg;
                    el.style.color = saved.color;
                    el.style.borderColor = saved.border;
                    el.removeAttribute('title');
                }
            });
            demoted.clear();
        };
    }, [data, embeddedInRoute]);

    if (loading) {
        if (!showEmptyState) return null;
        return (
            <div className={'cfsrv-card cfsrv-card--network'} data-cfsrv-root={'network'}>
                <div className={'cfsrv-submeta'}>Loading Cloudflare SRV configuration...</div>
            </div>
        );
    }

    if (!data || !data.configured || !data.eligible) {
        if (!showEmptyState && !error) return null;
        return (
            <div className={'cfsrv-card cfsrv-card--network'} data-cfsrv-root={'network'}>
                <div className={'cfsrv-header'}>
                    <div className={'cfsrv-title'}>
                        <FontAwesomeIcon icon={faGlobe} />
                        <span>Join Domain (Cloudflare SRV)</span>
                    </div>
                    <span className={'cfsrv-badge cfsrv-badge--warn'}>{error ? 'API Error' : 'Unavailable'}</span>
                </div>
                <p style={{ margin: 0, fontSize: '0.85rem', color: '#9ca3af' }}>
                    {error ||
                        'Automatic Cloudflare SRV join domains are not enabled for this server or have not been configured by the administrator yet.'}
                </p>
            </div>
        );
    }

    const normalizedInput = subdomain.trim().toLowerCase();
    const isValidFormat =
        normalizedInput.length >= data.min_length &&
        normalizedInput.length <= data.max_length &&
        SUBDOMAIN_PATTERN.test(normalizedInput);

    const handleCopy = async () => {
        if (!data.join_address) return;
        const ok = await copyToClipboard(data.join_address);
        if (ok) {
            setCopied(true);
            window.setTimeout(() => setCopied(false), 1600);
        }
    };

    const handleCopyFallback = async (e?: React.MouseEvent) => {
        if (e) e.stopPropagation();
        if (!data.fallback_address) return;
        const ok = await copyToClipboard(data.fallback_address);
        if (ok) {
            setCopiedFallback(true);
            window.setTimeout(() => setCopiedFallback(false), 1600);
        }
    };

    const handleSave = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!serverId) return;

        setError(null);
        setSuccess(null);

        if (!isValidFormat) {
            setError(
                `Subdomain must be ${data.min_length}-${data.max_length} characters using only lowercase letters, numbers, and hyphens.`
            );
            return;
        }

        setSaving(true);
        try {
            const updated = await updateServerSrv(serverId, normalizedInput);
            setData(updated);
            setSubdomain(updated.subdomain || normalizedInput);
            setSuccess(`Primary join address updated to ${updated.join_address}.`);
        } catch (err) {
            setError(extractApiError(err));
        } finally {
            setSaving(false);
        }
    };

    const handleReset = async () => {
        if (!serverId) return;

        setError(null);
        setSuccess(null);
        setSaving(true);
        try {
            const updated = await resetServerSrv(serverId);
            setData(updated);
            setSubdomain(updated.subdomain || '');
            setSuccess(`Join address reset to ${updated.join_address}.`);
        } catch (err) {
            setError(extractApiError(err));
        } finally {
            setSaving(false);
        }
    };

    return (
        <div ref={rootRef} data-cfsrv-root={'network'}>
            <div className={'cfsrv-card cfsrv-card--network'}>
                <div className={'cfsrv-header'}>
                    <div className={'cfsrv-title'}>
                        <FontAwesomeIcon icon={faGlobe} />
                        <span>Primary Connection Address</span>
                    </div>
                    <div style={{ display: 'flex', gap: '0.4rem', alignItems: 'center' }}>
                        <span className={'cfsrv-badge cfsrv-badge--primary'}>Primary</span>
                        {data.is_custom && <span className={'cfsrv-badge cfsrv-badge--custom'}>Custom</span>}
                        {!data.synced && <span className={'cfsrv-badge cfsrv-badge--warn'}>Sync Pending</span>}
                    </div>
                </div>

                {data.join_address && (
                    <div
                        role={'button'}
                        tabIndex={0}
                        className={'cfsrv-address-box'}
                        title={'Click to copy primary join address'}
                        onClick={handleCopy}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' || e.key === ' ') {
                                e.preventDefault();
                                handleCopy();
                            }
                        }}
                    >
                        <span className={'cfsrv-address-text'}>{data.join_address}</span>
                        <FontAwesomeIcon
                            icon={copied ? faCheck : faCopy}
                            className={copied ? 'text-green-400' : 'text-neutral-400'}
                        />
                    </div>
                )}

                <div className={'cfsrv-submeta'}>
                    {data.fallback_address ? (
                        <button
                            type={'button'}
                            className={'cfsrv-copy-inline'}
                            onClick={handleCopyFallback}
                            title={`Click to copy fallback: ${data.fallback_address}`}
                        >
                            <span>
                                Fallback Address: <code>{data.fallback_address}</code>
                            </span>
                            <FontAwesomeIcon
                                icon={copiedFallback ? faCheck : faCopy}
                                className={copiedFallback ? 'text-green-400' : 'text-neutral-400'}
                                style={{ flexShrink: 0 }}
                            />
                            {copiedFallback && <span style={{ color: '#34d399', fontWeight: 600 }}>Copied!</span>}
                        </button>
                    ) : (
                        <span>No fallback allocation</span>
                    )}
                </div>

                {!data.synced && (
                    <div className={'cfsrv-alert cfsrv-alert--error'}>
                        Your custom domain is currently syncing. Use the fallback address in the meantime.
                    </div>
                )}

                {data.can_edit && (
                    <form onSubmit={handleSave}>
                        <div className={'cfsrv-form-row'}>
                            <div className={'cfsrv-input-group'}>
                                <input
                                    type={'text'}
                                    className={'cfsrv-input'}
                                    value={subdomain}
                                    onChange={(e) => setSubdomain(e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))}
                                    placeholder={'my-server'}
                                    maxLength={data.max_length}
                                    disabled={saving}
                                    aria-label={'Custom subdomain'}
                                />
                                <span className={'cfsrv-domain-suffix'}>.{data.domain}</span>
                            </div>

                            <button
                                type={'submit'}
                                className={'cfsrv-btn cfsrv-btn--primary'}
                                disabled={saving || !isValidFormat || normalizedInput === data.subdomain}
                            >
                                <FontAwesomeIcon icon={saving ? faSpinner : faCheck} spin={saving} />
                                <span>{saving ? 'Saving...' : 'Save Address'}</span>
                            </button>

                            {data.is_custom && (
                                <button
                                    type={'button'}
                                    className={'cfsrv-btn cfsrv-btn--secondary'}
                                    onClick={handleReset}
                                    disabled={saving}
                                    title={'Reset to server-name address'}
                                >
                                    <FontAwesomeIcon icon={faUndo} />
                                    <span>Reset</span>
                                </button>
                            )}
                        </div>
                    </form>
                )}

                {error && <div className={'cfsrv-alert cfsrv-alert--error'}>{error}</div>}
                {success && <div className={'cfsrv-alert cfsrv-alert--success'}>{success}</div>}
            </div>

            {!embeddedInRoute && data.join_address && (
                <>
                    <div className={'cfsrv-secondary-heading'}>Primary Allocation</div>
                    <div className={'cfsrv-alloc-row'}>
                        <button
                            type={'button'}
                            className={'cfsrv-alloc-col cfsrv-alloc-btn'}
                            onClick={handleCopy}
                            title={`Click to copy join address: ${data.join_address}`}
                        >
                            <span className={'cfsrv-alloc-label'}>Join Address</span>
                            <span className={'cfsrv-alloc-value-row'}>
                                <code className={'cfsrv-alloc-value'}>{data.join_address}</code>
                                <FontAwesomeIcon
                                    icon={copied ? faCheck : faCopy}
                                    className={copied ? 'text-green-400' : 'text-neutral-400'}
                                />
                            </span>
                        </button>
                        <div className={'cfsrv-alloc-col'}>
                            <span className={'cfsrv-alloc-label'}>Port</span>
                            <code className={'cfsrv-alloc-value'}>Default (SRV)</code>
                        </div>
                        {data.fallback_address && (
                            <button
                                type={'button'}
                                className={'cfsrv-alloc-col cfsrv-alloc-btn'}
                                onClick={handleCopyFallback}
                                title={`Click to copy fallback address: ${data.fallback_address}`}
                            >
                                <span className={'cfsrv-alloc-label'}>Fallback Address</span>
                                <span className={'cfsrv-alloc-value-row'}>
                                    <code className={'cfsrv-alloc-value'}>{data.fallback_address}</code>
                                    <FontAwesomeIcon
                                        icon={copiedFallback ? faCheck : faCopy}
                                        className={copiedFallback ? 'text-green-400' : 'text-neutral-400'}
                                    />
                                </span>
                            </button>
                        )}
                        <div className={'cfsrv-alloc-actions'}>
                            <span className={'cfsrv-badge cfsrv-badge--primary'}>Primary</span>
                        </div>
                    </div>

                    <div className={'cfsrv-secondary-heading'}>Fallback Allocations (Secondary)</div>
                </>
            )}
        </div>
    );
};

export default NetworkSrvManager;
