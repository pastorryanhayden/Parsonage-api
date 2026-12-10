import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useNavigate, useLocation } from 'react-router'
import { toast } from 'sonner'
import { ImagePlus, MoreHorizontal, PenLine, Trash2, X } from 'lucide-react'

import { errorMessage } from '@/lib/api'
import { shortDate } from '@/lib/dates'
import type { JournalEntry, JournalPhoto } from '@/lib/types'
import { useFamily } from '@/hooks/useFamily'
import { useAddJournalEntry, useDeleteJournalEntry, useDeleteJournalPhoto, useJournal, useUpdateJournalEntry } from '@/hooks/queries'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { ColorDot, EmptyState, ErrorAlert, Field, PageHeader, Spinner } from '@/components/common'

const MAX_PHOTOS = 20

/** The family journal. /journal/new opens straight to a new entry. */
export function JournalPage() {
  const journal = useJournal()
  const navigate = useNavigate()
  const location = useLocation()
  const writing = location.pathname.endsWith('/journal/new')
  const [editing, setEditing] = useState<JournalEntry | null>(null)
  const [viewing, setViewing] = useState<JournalPhoto | null>(null)
  const entries = journal.data?.pages.flatMap((p) => p.entries) ?? []

  return (
    <>
      <PageHeader
        title="Journal"
        subtitle="The family’s days, in words and photos."
        actions={
          <Button onClick={() => navigate('/journal/new')}>
            <PenLine />
            New entry
          </Button>
        }
      />
      {journal.isError && <ErrorAlert error={journal.error} onRetry={() => journal.refetch()} />}
      {journal.isPending && <Skeleton className="h-40" />}
      {journal.isSuccess && entries.length === 0 && <EmptyState>Nothing here yet. Write the first entry.</EmptyState>}

      <div className="grid gap-4">
        {entries.map((entry) => (
          <EntryCard key={entry.id} entry={entry} onEdit={() => setEditing(entry)} onPhoto={setViewing} />
        ))}
      </div>

      {journal.hasNextPage && (
        <div className="mt-4 flex justify-center">
          <Button variant="outline" onClick={() => journal.fetchNextPage()} disabled={journal.isFetchingNextPage}>
            {journal.isFetchingNextPage && <Spinner />}
            Older entries
          </Button>
        </div>
      )}

      <NewEntryDialog open={writing} onClose={() => navigate('/journal', { replace: true })} />
      {editing && <EditEntryDialog entry={editing} onClose={() => setEditing(null)} />}
      <Dialog open={viewing !== null} onOpenChange={(o) => !o && setViewing(null)}>
        <DialogContent className="max-w-3xl p-2">
          <DialogTitle className="sr-only">Photo</DialogTitle>
          {viewing && <img src={viewing.url} alt="" className="max-h-[80dvh] w-full rounded object-contain" />}
        </DialogContent>
      </Dialog>
    </>
  )
}

function EntryCard({ entry, onEdit, onPhoto }: { entry: JournalEntry; onEdit: () => void; onPhoto: (p: JournalPhoto) => void }) {
  const remove = useDeleteJournalEntry()

  return (
    <article className="rounded-lg border p-4">
      <header className="mb-2 flex items-center justify-between gap-2">
        <div className="flex min-w-0 items-center gap-2 text-sm">
          <ColorDot color={entry.author.color} />
          <span className="font-medium">{entry.author.name ?? 'Someone'}</span>
          <span className="text-muted-foreground">{shortDate(entry.entry_date)}</span>
        </div>
        {entry.can_edit && (
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="ghost" size="icon" aria-label="Entry options">
                <MoreHorizontal />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuItem onSelect={onEdit}>
                <PenLine />
                Edit
              </DropdownMenuItem>
              <DropdownMenuItem
                variant="destructive"
                onSelect={() => {
                  if (!window.confirm('Delete this entry and its photos?')) return
                  remove.mutate(entry.id, { onError: (err) => toast.error(errorMessage(err)) })
                }}
              >
                <Trash2 />
                Delete
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        )}
      </header>
      {entry.body && <p className="whitespace-pre-wrap">{entry.body}</p>}
      {entry.photos.length > 0 && (
        <div className="mt-3 grid grid-cols-3 gap-1.5 sm:grid-cols-4">
          {entry.photos.map((photo) => (
            <button key={photo.id} type="button" onClick={() => onPhoto(photo)} className="overflow-hidden rounded" aria-label="Open photo">
              <img src={photo.thumb_url} alt="" loading="lazy" className="aspect-square w-full object-cover" />
            </button>
          ))}
        </div>
      )}
    </article>
  )
}

function NewEntryDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { today } = useFamily()
  const add = useAddJournalEntry()
  const [body, setBody] = useState('')
  const [date, setDate] = useState(today)
  const [photos, setPhotos] = useState<File[]>([])
  const picker = useRef<HTMLInputElement>(null)
  const previews = usePreviews(photos)

  useEffect(() => {
    if (open) setDate(today)
  }, [open, today])

  function close() {
    setBody('')
    setPhotos([])
    onClose()
  }

  function submit(e: FormEvent) {
    e.preventDefault()
    add.mutate(
      { body, entry_date: date, photos },
      {
        onSuccess: () => {
          toast.success('Saved to the journal')
          close()
        },
        onError: (err) => toast.error(errorMessage(err)),
      },
    )
  }

  return (
    <Dialog open={open} onOpenChange={(o) => !o && close()}>
      <DialogContent>
        <form onSubmit={submit} className="grid gap-4">
          <DialogHeader>
            <DialogTitle>New journal entry</DialogTitle>
          </DialogHeader>
          <Textarea aria-label="Entry" value={body} onChange={(e) => setBody(e.target.value)} placeholder="What happened today?" rows={5} autoFocus />
          <div className="flex flex-wrap gap-1.5">
            {previews.map((src, i) => (
              <div key={src} className="relative">
                <img src={src} alt="" className="size-20 rounded object-cover" />
                <button
                  type="button"
                  aria-label="Remove photo"
                  className="bg-background/90 absolute top-1 right-1 rounded-full p-0.5"
                  onClick={() => setPhotos(photos.filter((_, j) => j !== i))}
                >
                  <X className="size-3.5" />
                </button>
              </div>
            ))}
            {photos.length < MAX_PHOTOS && (
              <Button type="button" variant="outline" className="size-20 flex-col gap-1 text-xs" onClick={() => picker.current?.click()}>
                <ImagePlus />
                Photos
              </Button>
            )}
            <input
              ref={picker}
              type="file"
              accept="image/jpeg,image/png,image/webp"
              multiple
              hidden
              data-testid="photo-input"
              onChange={(e) => {
                setPhotos([...photos, ...Array.from(e.target.files ?? [])].slice(0, MAX_PHOTOS))
                e.target.value = ''
              }}
            />
          </div>
          <Field label="Date" htmlFor="entry-date" className="max-w-48">
            <Input id="entry-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} required />
          </Field>
          <DialogFooter>
            <Button type="submit" disabled={add.isPending || (!body.trim() && photos.length === 0)}>
              {add.isPending && <Spinner />}
              Save entry
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

function EditEntryDialog({ entry, onClose }: { entry: JournalEntry; onClose: () => void }) {
  const update = useUpdateJournalEntry()
  const removePhoto = useDeleteJournalPhoto()
  const [body, setBody] = useState(entry.body ?? '')
  const [date, setDate] = useState(entry.entry_date)
  const [photos, setPhotos] = useState(entry.photos)

  function submit(e: FormEvent) {
    e.preventDefault()
    update.mutate(
      { id: entry.id, body: body.trim() || null, entry_date: date },
      { onSuccess: onClose, onError: (err) => toast.error(errorMessage(err)) },
    )
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <form onSubmit={submit} className="grid gap-4">
          <DialogHeader>
            <DialogTitle>Edit entry</DialogTitle>
          </DialogHeader>
          <Textarea aria-label="Entry" value={body} onChange={(e) => setBody(e.target.value)} rows={5} />
          {photos.length > 0 && (
            <div className="flex flex-wrap gap-1.5">
              {photos.map((photo) => (
                <div key={photo.id} className="relative">
                  <img src={photo.thumb_url} alt="" className="size-20 rounded object-cover" />
                  <button
                    type="button"
                    aria-label="Delete photo"
                    className="bg-background/90 absolute top-1 right-1 rounded-full p-0.5"
                    onClick={() =>
                      removePhoto.mutate(photo.id, {
                        onSuccess: () => setPhotos(photos.filter((p) => p.id !== photo.id)),
                        onError: (err) => toast.error(errorMessage(err)),
                      })
                    }
                  >
                    <X className="size-3.5" />
                  </button>
                </div>
              ))}
            </div>
          )}
          <Field label="Date" htmlFor="edit-entry-date" className="max-w-48">
            <Input id="edit-entry-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} required />
          </Field>
          <DialogFooter>
            <Button type="submit" disabled={update.isPending}>
              {update.isPending && <Spinner />}
              Save
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

/** Object URLs for picked photos, released when they change. */
function usePreviews(files: File[]): string[] {
  const [urls, setUrls] = useState<string[]>([])
  useEffect(() => {
    if (typeof URL.createObjectURL !== 'function') return
    const made = files.map((f) => URL.createObjectURL(f))
    setUrls(made)
    return () => made.forEach((u) => URL.revokeObjectURL(u))
  }, [files])
  return urls
}
