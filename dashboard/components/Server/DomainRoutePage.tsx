import React from 'react';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import NetworkSrvManager from './NetworkSrvManager';

const DomainRoutePage: React.FC = () => {
    return (
        <ServerContentBlock title={'Join Domain'}>
            <NetworkSrvManager embeddedInRoute={true} showEmptyState={true} />
        </ServerContentBlock>
    );
};

export default DomainRoutePage;
