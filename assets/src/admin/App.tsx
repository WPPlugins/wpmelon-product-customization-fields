import { useState } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { TooltipProvider } from '@/components/ui/tooltip';
import { Toaster } from '@/components/ui/sonner';
import { GroupListScreen } from '@/components/list/GroupListScreen';
import { GroupEditor } from '@/components/editor/GroupEditor';
import { useRoute } from '@/utils/navigation';

export function App() {
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: { refetchOnWindowFocus: false, retry: 1 },
        },
      })
  );
  const route = useRoute();

  return (
    <QueryClientProvider client={client}>
      <TooltipProvider delayDuration={300}>
        {route.screen === 'edit' ? (
          <GroupEditor key={String(route.groupId)} groupId={route.groupId} />
        ) : (
          <GroupListScreen tab={route.screen === 'overview' || route.screen === 'settings' ? route.screen : 'groups'} />
        )}
        <Toaster />
      </TooltipProvider>
    </QueryClientProvider>
  );
}
