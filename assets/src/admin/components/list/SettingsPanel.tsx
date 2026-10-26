import { __ } from '@wordpress/i18n';
import { Switch } from '@/components/ui/switch';
import { useSaveSettings, useSettings } from '@/hooks/useSettings';

/** Store-wide settings. Each switch saves on change. */
export function SettingsPanel() {
  const settings = useSettings();
  const save = useSaveSettings();
  const removeData = settings.data?.remove_data ?? false;

  return (
    <div
      className="wpm-pcf-max-w-[760px] wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-5"
      data-testid="wpm-pcf-settings"
    >
      <h2 className="wpm-pcf-mb-4 wpm-pcf-text-[15px] wpm-pcf-font-semibold">{__('When the plugin is deleted', 'wpmelon-product-customization-fields')}</h2>
      <label className="wpm-pcf-flex wpm-pcf-cursor-pointer wpm-pcf-items-start wpm-pcf-gap-3">
        <Switch
          checked={removeData}
          disabled={settings.isLoading || save.isPending}
          onCheckedChange={(on) => save.mutate({ remove_data: on })}
          data-testid="wpm-pcf-setting-remove-data"
        />
        <span>
          <span className="wpm-pcf-block wpm-pcf-text-[13px] wpm-pcf-font-medium">
            {__('Remove all data when the plugin is deleted', 'wpmelon-product-customization-fields')}
          </span>
          <span className="wpm-pcf-mt-1 wpm-pcf-block wpm-pcf-text-[12px] wpm-pcf-text-text-secondary">
            {__(
              'Deletes the option groups, the groups attached to products, and the files customers uploaded. Options already on orders stay on the orders. Deactivating the plugin never deletes anything.',
              'wpmelon-product-customization-fields'
            )}
          </span>
        </span>
      </label>
    </div>
  );
}
