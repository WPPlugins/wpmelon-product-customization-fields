import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { ProBadge } from '@/components/shared/ProBadge';
import { ProUpgradeDialog } from '@/components/shared/ProUpgradeDialog';
import { useEditorStore } from '@/store/editor';
import { useProReady } from '@/hooks/useProReady';
import { proRegistry } from '@/utils/pro-registry';

/** "Add field" menu: the registered types (inputs, then text elements), plus the image swatch upsell in Free. */
export function AddFieldMenu() {
  useProReady();
  const addField = useEditorStore((s) => s.addField);
  const [upsellOpen, setUpsellOpen] = useState(false);
  const types = window.wpmPcf?.fieldTypes ?? [];
  const hasImageSwatch = types.some((t) => t.type === 'image_swatch') || proRegistry.fieldTypes.some((t) => t.type === 'image_swatch');

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="outline" className="wpm-pcf-w-full" data-testid="wpm-pcf-add-field">
            <Plus />
            {__('Add field', 'wpmelon-product-customization-fields')}
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" className="wpm-pcf-w-56">
          {types
            .filter((type) => !type.isContent)
            .map((type) => (
              <DropdownMenuItem key={type.type} onSelect={() => addField(type.type, type.label)} data-field-type={type.type}>
                {type.label}
              </DropdownMenuItem>
            ))}
          {proRegistry.fieldTypes
            .filter((reg) => !types.some((t) => t.type === reg.type))
            .map((reg) => (
              <DropdownMenuItem key={reg.type} onSelect={() => addField(reg.type, reg.label)}>
                {reg.label}
              </DropdownMenuItem>
            ))}
          {types.some((type) => type.isContent) && <DropdownMenuSeparator />}
          {types
            .filter((type) => type.isContent)
            .map((type) => (
              <DropdownMenuItem key={type.type} onSelect={() => addField(type.type, type.label)} data-field-type={type.type}>
                {type.label}
              </DropdownMenuItem>
            ))}
          {!hasImageSwatch && !window.wpmPcf?.isPro && (
            <>
              <DropdownMenuSeparator />
              <DropdownMenuItem onSelect={() => setUpsellOpen(true)} data-upsell="image-swatches">
                <span className="wpm-pcf-flex-1">{__('Image swatch', 'wpmelon-product-customization-fields')}</span>
                <ProBadge asLabel feature="image-swatches" />
              </DropdownMenuItem>
            </>
          )}
        </DropdownMenuContent>
      </DropdownMenu>
      <ProUpgradeDialog open={upsellOpen} onOpenChange={setUpsellOpen} feature="image-swatches" />
    </>
  );
}
