import { __ } from '@wordpress/i18n';
import type { Assignment, AssignmentLists, AssignmentScope } from '@/types/schema';
import { useEditorStore } from '@/store/editor';
import { EntityPicker } from './EntityPicker';

interface AssignmentPanelProps {
  assignment: Assignment;
}

export function AssignmentPanel({ assignment }: AssignmentPanelProps) {
  const setAssignment = useEditorStore((s) => s.setAssignment);
  const setScope = (scope: AssignmentScope) => setAssignment({ ...assignment, scope });
  const setList = (side: 'include' | 'exclude', key: keyof AssignmentLists, ids: number[]) =>
    setAssignment({ ...assignment, [side]: { ...assignment[side], [key]: ids } });

  const scopes: { value: AssignmentScope; title: string; text: string }[] = [
    {
      value: 'none',
      title: __('Only where attached', 'wpmelon-product-customization-fields'),
      text: __('Attach this group on a product’s edit screen: Product data → Product options.', 'wpmelon-product-customization-fields'),
    },
    {
      value: 'all',
      title: __('All products', 'wpmelon-product-customization-fields'),
      text: __('Every simple and variable product, except the ones you exclude.', 'wpmelon-product-customization-fields'),
    },
    {
      value: 'rules',
      title: __('Specific products, categories or tags', 'wpmelon-product-customization-fields'),
      text: __('Products that match any of the choices below. Categories include their sub-categories.', 'wpmelon-product-customization-fields'),
    },
  ];

  return (
    <div className="wpm-pcf-max-w-[760px] wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-5" data-testid="wpm-pcf-assignment">
      <fieldset className="wpm-pcf-m-0 wpm-pcf-mb-5 wpm-pcf-border-0 wpm-pcf-p-0">
        <legend className="wpm-pcf-mb-3 wpm-pcf-text-[13px] wpm-pcf-font-semibold">
          {__('Where does this group appear?', 'wpmelon-product-customization-fields')}
        </legend>
        <div className="wpm-pcf-flex wpm-pcf-flex-col wpm-pcf-gap-2">
          {scopes.map((scope) => (
            <label
              key={scope.value}
              className={`wpm-pcf-flex wpm-pcf-cursor-pointer wpm-pcf-items-start wpm-pcf-gap-3 wpm-pcf-rounded-md wpm-pcf-border wpm-pcf-p-3 ${
                assignment.scope === scope.value ? 'wpm-pcf-border-brand-500 wpm-pcf-bg-brand-50' : 'wpm-pcf-border-border hover:wpm-pcf-border-border-strong'
              }`}
            >
              <input
                type="radio"
                name="wpm-pcf-scope"
                value={scope.value}
                checked={assignment.scope === scope.value}
                onChange={() => setScope(scope.value)}
                className="wpm-pcf-m-0 wpm-pcf-mt-0.5"
              />
              <span>
                <span className="wpm-pcf-block wpm-pcf-text-[13px] wpm-pcf-font-semibold">{scope.title}</span>
                <span className="wpm-pcf-block wpm-pcf-text-[12px] wpm-pcf-text-text-secondary">{scope.text}</span>
              </span>
            </label>
          ))}
        </div>
      </fieldset>

      {assignment.scope === 'rules' && (
        <div className="wpm-pcf-mb-2">
          <h3 className="wpm-pcf-mb-3 wpm-pcf-text-[13px] wpm-pcf-font-semibold">{__('Show on', 'wpmelon-product-customization-fields')}</h3>
          <EntityPicker kind="products" label={__('Products', 'wpmelon-product-customization-fields')} placeholder={__('Search products…', 'wpmelon-product-customization-fields')} value={assignment.include.products} onChange={(ids) => setList('include', 'products', ids)} />
          <EntityPicker kind="categories" label={__('Categories', 'wpmelon-product-customization-fields')} placeholder={__('Search categories…', 'wpmelon-product-customization-fields')} value={assignment.include.categories} onChange={(ids) => setList('include', 'categories', ids)} />
          <EntityPicker kind="tags" label={__('Tags', 'wpmelon-product-customization-fields')} placeholder={__('Search tags…', 'wpmelon-product-customization-fields')} value={assignment.include.tags} onChange={(ids) => setList('include', 'tags', ids)} />
        </div>
      )}

      {assignment.scope !== 'none' && (
        <div className="wpm-pcf-border-t wpm-pcf-border-border-subtle wpm-pcf-pt-4">
          <h3 className="wpm-pcf-mb-1 wpm-pcf-text-[13px] wpm-pcf-font-semibold">{__('Except', 'wpmelon-product-customization-fields')}</h3>
          <p className="wpm-pcf-mb-3 wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">
            {__('A group attached on a product’s edit screen always applies there, even if excluded here.', 'wpmelon-product-customization-fields')}
          </p>
          <EntityPicker kind="products" label={__('Products', 'wpmelon-product-customization-fields')} placeholder={__('Search products…', 'wpmelon-product-customization-fields')} value={assignment.exclude.products} onChange={(ids) => setList('exclude', 'products', ids)} />
          <EntityPicker kind="categories" label={__('Categories', 'wpmelon-product-customization-fields')} placeholder={__('Search categories…', 'wpmelon-product-customization-fields')} value={assignment.exclude.categories} onChange={(ids) => setList('exclude', 'categories', ids)} />
          <EntityPicker kind="tags" label={__('Tags', 'wpmelon-product-customization-fields')} placeholder={__('Search tags…', 'wpmelon-product-customization-fields')} value={assignment.exclude.tags} onChange={(ids) => setList('exclude', 'tags', ids)} />
        </div>
      )}
    </div>
  );
}
