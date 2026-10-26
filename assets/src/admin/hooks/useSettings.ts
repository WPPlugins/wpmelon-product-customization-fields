import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { __ } from '@wordpress/i18n';
import { errorMessage, fetchSettings, updateSettings, type Settings } from '@/utils/api';

export const settingsKey = ['settings'] as const;

export function useSettings() {
  return useQuery({ queryKey: settingsKey, queryFn: fetchSettings });
}

/** Saves a partial change right away (switches have no Save button). */
export function useSaveSettings() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (changes: Settings) => updateSettings(changes),
    onSuccess: (settings) => {
      client.setQueryData(settingsKey, settings);
      toast.success(__('Settings saved.', 'wpmelon-product-customization-fields'));
    },
    onError: (error) => toast.error(errorMessage(error)),
  });
}
