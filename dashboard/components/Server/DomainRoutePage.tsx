import React, { useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCheck, faCopy, faNetworkWired } from '@fortawesome/free-solid-svg-icons';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import { ServerContext } from '@/state/server';
import { copyToClipboard } from '../api';
import NetworkSrvManager from './NetworkSrvManager';

const DomainRoutePage: React.FC = () => {
    const allocations = ServerContext.useStoreState((state) => state.server.data?.allocations || []);
    const [copiedId, setCopiedId] = useState<number | null>(null);

    const handleCopyAlloc = async (id: number, addr: string) => {
        const ok = await copyToClipboard(addr);
        if (ok) {
            setCopiedId(id);
            window.setTimeout(() => setCopiedId(null), 1500);
        }
    };

    return (
        <ServerContentBlock title={'Join Domain'}>
            <NetworkSrvManager embeddedInRoute={true} showEmptyState={true} />

            {allocations.length > 0 && (
                <div data-cfsrv-root={'domain-allocs'}>
                    <div className={'cfsrv-secondary-heading'}>Server Allocations (Fallback)</div>
                    {allocations.map((alloc) => {
                        const host = alloc.alias || alloc.ip;
                        const fullAddr = `${host}:${alloc.port}`;
                        const isCopied = copiedId === alloc.id;
                        return (
                            <div
                                key={alloc.id}
                                className={'cfsrv-alloc-row cfsrv-alloc-row--secondary'}
                                onClick={() => handleCopyAlloc(alloc.id, fullAddr)}
                                role={'button'}
                                tabIndex={0}
                            >
                                <div className={'cfsrv-alloc-col'}>
                                    <span className={'cfsrv-alloc-label'}>
                                        <FontAwesomeIcon icon={faNetworkWired} style={{ marginRight: '0.35rem' }} />
                                        Hostname / IP
                                    </span>
                                    <span className={'cfsrv-alloc-value-row'}>
                                        <code className={'cfsrv-alloc-value'}>{host}</code>
                                    </span>
                                </div>
                                <div className={'cfsrv-alloc-col'}>
                                    <span className={'cfsrv-alloc-label'}>Port</span>
                                    <code className={'cfsrv-alloc-value'}>{alloc.port}</code>
                                </div>
                                {alloc.notes && (
                                    <div className={'cfsrv-alloc-col'}>
                                        <span className={'cfsrv-alloc-label'}>Notes</span>
                                        <span className={'cfsrv-alloc-value'}>{alloc.notes}</span>
                                    </div>
                                )}
                                <div className={'cfsrv-alloc-actions'}>
                                    <span className={'cfsrv-badge cfsrv-badge--muted'}>
                                        {alloc.isDefault ? 'Default Fallback' : 'Secondary'}
                                    </span>
                                    <FontAwesomeIcon
                                        icon={isCopied ? faCheck : faCopy}
                                        className={isCopied ? 'text-green-400' : 'text-neutral-400'}
                                    />
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </ServerContentBlock>
    );
};

export default DomainRoutePage;
