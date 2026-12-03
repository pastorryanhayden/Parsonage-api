import { useState } from 'react'
import { toast } from 'sonner'
import { Bot, Copy, Link2Off, Mic } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import type { AssistantLink } from '@/lib/types'
import { useAssistantLinks, useCreateAssistantLink, useRevokeAssistantLink } from '@/hooks/queries'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { EmptyState, ErrorAlert } from '@/components/common'

const HOW_TO: Record<AssistantLink['kind'], string> = {
  claude: 'In Claude, open Settings, then Connectors, add a custom connector, and paste this link as its URL.',
  alexa: 'In the Alexa developer console, paste this link as your skill’s HTTPS endpoint (see alexa/README in the repo).',
}

async function copy(text: string) {
  try {
    await navigator.clipboard.writeText(text)
    toast.success('Link copied')
  } catch {
    toast.error('Couldn’t copy. Select the link and copy it yourself.')
  }
}

function lastUsed(at: string | null) {
  if (!at) return 'Not used yet'
  return `Last used ${new Date(at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })}`
}

/** Private links that let Claude and Alexa read and add to this family's lists, dinners and calendar. */
export function AssistantsCard() {
  const links = useAssistantLinks()
  const create = useCreateAssistantLink()
  const revoke = useRevokeAssistantLink()
  const [fresh, setFresh] = useState<AssistantLink | null>(null)

  function make(kind: AssistantLink['kind']) {
    create.mutate(
      { kind },
      { onSuccess: (link) => setFresh(link), onError: (e) => toast.error(errorMessage(e)) },
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Claude and Alexa</CardTitle>
        <CardDescription>
          A private link lets Claude or your Alexa skill use the lists, dinners and calendar, acting as you. Anyone with
          the link can too, so turn one off if it gets out.
        </CardDescription>
      </CardHeader>
      <CardContent className="grid gap-4">
        {links.isError && <ErrorAlert error={links.error} />}

        {fresh?.url && (
          <Alert>
            <AlertDescription className="grid gap-2">
              <p className="text-foreground font-medium">Your new {fresh.name} link. Copy it now: it won’t be shown again.</p>
              <div className="flex gap-2">
                <Input readOnly value={fresh.url} onFocus={(e) => e.currentTarget.select()} className="font-mono text-xs" aria-label={`${fresh.name} link`} />
                <Button variant="outline" size="icon" aria-label="Copy link" onClick={() => void copy(fresh.url!)}>
                  <Copy />
                </Button>
              </div>
              <p>{HOW_TO[fresh.kind]}</p>
              <Button variant="ghost" size="sm" className="justify-self-start" onClick={() => setFresh(null)}>
                I’ve copied it
              </Button>
            </AlertDescription>
          </Alert>
        )}

        {links.data?.length === 0 && !fresh && <EmptyState>No links yet.</EmptyState>}
        {links.data?.map((link) => (
          <div key={link.id} className="flex items-center justify-between gap-2 rounded-md border px-3 py-2">
            <div>
              <p className="font-medium">
                {link.name}
                {link.acts_as && <span className="text-muted-foreground font-normal"> · acts as {link.acts_as}</span>}
              </p>
              <p className="text-muted-foreground text-sm">{lastUsed(link.last_used_at)}</p>
            </div>
            <Button
              variant="ghost"
              size="sm"
              className="text-destructive"
              onClick={() => {
                if (confirm(`Turn off this ${link.name} link? Anything using it will stop working.`)) {
                  revoke.mutate(link.id, {
                    onSuccess: () => (fresh?.id === link.id && setFresh(null), toast.success('Link turned off')),
                    onError: (e) => toast.error(errorMessage(e)),
                  })
                }
              }}
            >
              <Link2Off />
              Turn off
            </Button>
          </div>
        ))}

        <div className="flex flex-wrap gap-2 border-t pt-4">
          <Button variant="outline" onClick={() => make('claude')} disabled={create.isPending}>
            <Bot />
            Make a Claude link
          </Button>
          <Button variant="outline" onClick={() => make('alexa')} disabled={create.isPending}>
            <Mic />
            Make an Alexa link
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}
