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
    const [copiedFallback, setCopiedFallback] = useState<boolean>(false);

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

    const handleCopyFallback = async () => {
        if (!data.fallback_address) return;
        const ok = await copyToClipboard(data.fallback_address);
        if (ok) {
            setCopiedFallback(true);
            window.setTimeout(() => setCopiedFallback(false), 1600);
        }
    };

    return (
        <div className={'cfsrv-terminal-wrap'} data-cfsrv-root={'terminal'}>
            <div className={'cfsrv-card cfsrv-card--terminal'}>
                <div className={'cfsrv-header'}>
                    <div className={'cfsrv-title'}>
                        <FontAwesomeIcon icon={faGlobe} style={{ flexShrink: 0 }} />
                        <span>Join Address</span>
                    </div>
                    <span className={'cfsrv-badge cfsrv-badge--primary'}>Primary</span>
                </div>

                <div
                    role={'button'}
                    tabIndex={0}
                    className={'cfsrv-address-box'}
                    title={`Click to copy: ${data.join_address}`}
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
                        style={{ flexShrink: 0 }}
                    />
                </div>

                <div className={'cfsrv-submeta'}>
                    {data.fallback_address ? (
                        <button
                            type={'button'}
                            className={'cfsrv-copy-inline'}
                            onClick={handleCopyFallback}
                            title={`Click to copy fallback: ${data.fallback_address}`}
                        >
                            <span>{copiedFallback ? 'Copied fallback!' : `Fallback: ${data.fallback_address}`}</span>
                            <FontAwesomeIcon icon={copiedFallback ? faCheck : faCopy} style={{ flexShrink: 0 }} />
                        </button>
                    ) : (
                        <span className={'cfsrv-submeta-fallback'}>SRV Active</span>
                    )}
                    {data.can_edit && serverId && (
                        <Link to={`/server/${serverId}/domain`} className={'cfsrv-link'}>
                            <FontAwesomeIcon icon={faPen} />
                            <span>Customize</span>
                        </Link>
                    )}
                </div>
            </div>
        </div>
    );
};

export default TerminalJoinAddress;
