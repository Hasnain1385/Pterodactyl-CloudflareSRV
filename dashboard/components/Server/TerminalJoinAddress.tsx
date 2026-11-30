import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCopy, faGlobe, faPen } from '@fortawesome/free-solid-svg-icons';
import { ServerContext } from '@/state/server';
import CopyOnClick from '@/components/elements/CopyOnClick';
import { getServerSrv, SrvStatusResponse } from '../api';

const TerminalJoinAddress: React.FC = () => {
    const serverId = ServerContext.useStoreState((state) => state.server.data?.id);
    const [data, setData] = useState<SrvStatusResponse | null>(null);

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

    return (
        <div className={'cfsrv-card'}>
            <div className={'cfsrv-header'}>
                <div className={'cfsrv-title'}>
                    <FontAwesomeIcon icon={faGlobe} />
                    <span>Join Address</span>
                </div>
                <span className={'cfsrv-badge cfsrv-badge--primary'}>Primary</span>
            </div>

            <CopyOnClick text={data.join_address}>
                <div className={'cfsrv-address-box'} title={'Click to copy join address'}>
                    <span className={'cfsrv-address-text'}>{data.join_address}</span>
                    <FontAwesomeIcon icon={faCopy} className={'text-neutral-400'} />
                </div>
            </CopyOnClick>

            <div className={'cfsrv-submeta'}>
                <span>
                    {data.fallback_address ? `Fallback: ${data.fallback_address}` : 'SRV Active'}
                </span>
                {data.can_edit && serverId && (
                    <Link to={`/server/${serverId}/network`} className={'cfsrv-link'}>
                        <FontAwesomeIcon icon={faPen} /> Customize
                    </Link>
                )}
            </div>
        </div>
    );
};

export default TerminalJoinAddress;
