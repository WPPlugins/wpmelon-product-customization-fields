import { __ } from '@wordpress/i18n';
import { Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/shared/PageHeader';
import { ProBadge } from '@/components/shared/ProBadge';
import { Tabs } from '@/components/shared/Tabs';
import { useGroups } from '@/hooks/useGroups';
import { useProReady } from '@/hooks/useProReady';
import { navigate } from '@/utils/navigation';
import { proRegistry } from '@/utils/pro-registry';
import { GroupList } from './GroupList';
import { OverviewUpsell } from './OverviewUpsell';
import { SettingsPanel } from './SettingsPanel';

interface GroupListScreenProps {
  tab: 'groups' | 'overview' | 'settings';
}

export function GroupListScreen({ tab }: GroupListScreenProps) {
  useProReady();
  const groups = useGroups();
  const OverviewSlot = proRegistry.overviewScreen;

  return (
    <div className="wpm-pcf-wrap" data-testid="wpm-pcf-list">
      <PageHeader
        title={__('Product Options', 'wpmelon-product-customization-fields')}
        description={__(
          'Option groups add fields to the product page. Each choice can change the price.',
          'wpmelon-product-customization-fields'
        )}
        actions={
          <Button onClick={() => navigate({ screen: 'edit', groupId: 'new' })} data-testid="wpm-pcf-add-group">
            <Plus />
            {__('Add option group', 'wpmelon-product-customization-fields')}
          </Button>
        }
      />

      <Tabs
        label={__('Product Options sections', 'wpmelon-product-customization-fields')}
        value={tab}
        onChange={(value) => navigate({ screen: value === 'overview' || value === 'settings' ? value : 'list' })}
        items={[
          { value: 'groups', label: __('Option groups', 'wpmelon-product-customization-fields') },
          {
            value: 'overview',
            label: (
              <>
                {__('Catalog overview', 'wpmelon-product-customization-fields')}
                {!OverviewSlot && <ProBadge asLabel feature="catalog-overview" />}
              </>
            ),
          },
          { value: 'settings', label: __('Settings', 'wpmelon-product-customization-fields') },
        ]}
      />

      {tab === 'settings' ? (
        <SettingsPanel />
      ) : tab === 'overview' ? (
        OverviewSlot ? (
          <OverviewSlot groups={groups.data ?? []} />
        ) : (
          <OverviewUpsell />
        )
      ) : (
        <GroupList query={groups} />
      )}
    </div>
  );
}
