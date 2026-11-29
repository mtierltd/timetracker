<template>
	<NcAppContent>
		<div class="view-page">
			<h1 class="page-title">Timer</h1>

			<!-- running: the current entry, editable, with its live time and Stop -->
			<div v-if="isRunning" class="timer-card running-card">
				<span class="running-dot" aria-hidden="true" />
				<NcTextField :model-value="runningNameDraft ?? runningEntry.name"
					class="timer-name"
					label="Running"
					@update:model-value="(v) => (runningNameDraft = v)"
					@keydown.enter.prevent="renameRunning"
					@blur="renameRunning" />
				<NcSelect :model-value="projectFor(runningEntry)"
					:options="projects"
					label="name"
					placeholder="Project"
					class="timer-select"
					@update:model-value="(p) => updateProject(runningEntry, p)" />
				<NcSelect :model-value="runningEntry.tags || []"
					:options="tags"
					label="name"
					multiple
					placeholder="Tags"
					class="timer-select"
					@update:model-value="(t) => updateTags(runningEntry, t)" />
				<div class="running-time">
					<span class="live-timer">{{ liveTimerText }}</span>
					<span class="running-since">since {{ formatClock(runningEntry.start) }}</span>
				</div>
				<NcButton variant="primary" @click="stopTimer">
					<template #icon><span class="icon-pause-white" /></template>
					Stop
				</NcButton>
			</div>

			<!-- name, project and tags for the next timer; while one runs,
			     starting it stops the running one (task switching, #298) -->
			<form class="timer-card" :class="{ 'switch-bar': isRunning }" @submit.prevent="startFromBar">
				<NcTextField v-model="newTimer.name"
					class="timer-name"
					:label="isRunning ? 'Switch to…' : 'What are you working on?'" />
				<NcSelect v-model="newTimer.project"
					:options="projects"
					label="name"
					placeholder="Project"
					class="timer-select" />
				<NcSelect v-model="newTimer.tags"
					:options="tags"
					label="name"
					multiple
					placeholder="Tags"
					class="timer-select" />
				<NcButton :variant="isRunning ? 'secondary' : 'primary'"
					type="submit"
					:title="isRunning ? 'Stop the running timer and start this one' : ''">
					<template #icon><span :class="isRunning ? 'icon-play' : 'icon-play-white'" /></template>
					{{ isRunning ? 'Switch' : 'Start' }}
				</NcButton>
			</form>

			<div class="add-entry">
				<NcButton variant="secondary" @click="openManualEntry">
					<template #icon><span class="icon-add" /></template>
					Add entry manually
				</NcButton>
				<span class="hint">for time you didn't track with the timer</span>
			</div>

			<div class="date-range">
				<select class="native-select" @change="applyPreset($event.target.value); $event.target.value = ''">
					<option value="" disabled selected>Quick range...</option>
					<option v-for="p in presets" :key="p.key" :value="p.key">{{ p.label }}</option>
				</select>
				<NcDateTimePicker v-model="rangeFrom" type="date" :clearable="false" />
				<span>to</span>
				<NcDateTimePicker v-model="rangeTo" type="date" :clearable="false" />
				<NcButton @click="loadWorkIntervals">Refresh</NcButton>
				<NcButton v-if="foldableKeys.length"
					variant="tertiary"
					class="fold-all"
					@click="setAllFolded(!allFolded)">
					<template #icon><NcIconSvgWrapper :path="allFolded ? chevronRight : chevronDown" /></template>
					{{ allFolded ? 'Unfold all' : 'Fold all' }}
				</NcButton>
			</div>

			<div v-for="day in groupedDays" :key="day.label" class="day-group">
				<h2 class="day-heading">
					<span>{{ day.label }}</span>
					<span class="day-total" title="Total of the day">{{ formatDuration(totalOf(day.entries)) }}</span>
				</h2>
				<div class="table-scroll">
				<table class="entity-table">
					<thead>
						<tr>
							<th></th>
							<th>Name / Details</th>
							<th>Project</th>
							<th>Tags</th>
							<th>Time</th>
							<th>Duration</th>
							<th>Cost</th>
							<th></th>
						</tr>
					</thead>
					<tbody v-for="group in day.groups" :key="group.name" :class="{ 'name-group': group.children.length > 1 }">
						<tr v-if="group.children.length > 1" class="group-row">
							<td>
								<NcButton variant="tertiary" aria-label="Resume" @click="resume(group.children[0])">
									<template #icon><span class="icon-play" /></template>
								</NcButton>
							</td>
							<td colspan="3">
								<button type="button"
									class="group-toggle"
									:aria-expanded="isFolded(day, group) ? 'false' : 'true'"
									:title="isFolded(day, group) ? 'Unfold' : 'Fold'"
									@click="toggleFolded(day, group)">
									<span class="group-chevron"><NcIconSvgWrapper :path="isFolded(day, group) ? chevronRight : chevronDown" :size="20" /></span>
									<span class="group-name">{{ group.name }}</span>
									<span class="group-count" :title="`${group.children.length} entries`">{{ group.children.length }}</span>
								</button>
							</td>
							<td></td>
							<td class="group-total">{{ formatDuration(totalOf(group.children)) }}</td>
							<td colspan="2"></td>
						</tr>
							<tr v-for="item in visibleChildren(day, group)"
								:key="item.id"
								:class="{ 'in-group': group.children.length > 1, 'running-row': isRunningItem(item), 'just-added': item.id === highlightId }">
								<td>
									<NcButton v-if="isRunningItem(item)" variant="tertiary" aria-label="Stop" title="Stop" @click="stopTimer">
										<template #icon><span class="icon-pause" /></template>
									</NcButton>
									<NcButton v-else variant="tertiary" aria-label="Resume" title="Continue this entry" @click="resume(item)">
										<template #icon><span class="icon-play" /></template>
									</NcButton>
								</td>
								<td class="editable" @click="openEditNameDetails(item)">
									<div class="wi-name">
										{{ item.name }}
										<span v-if="isRunningItem(item)" class="running-badge">Running</span>
									</div>
									<div v-if="item.details" class="wi-details">{{ item.details }}</div>
								</td>
								<td>
									<NcSelect :model-value="projectFor(item)"
										:options="projects"
										label="name"
										placeholder="Project"
										style="min-width: 160px;"
										@update:model-value="(p) => updateProject(item, p)" />
								</td>
								<td>
									<NcSelect :model-value="item.tags"
										:options="tags"
										label="name"
										multiple
										taggable
										push-tags
										placeholder="Tags"
										style="min-width: 160px;"
										@update:model-value="(t) => updateTags(item, t)" />
								</td>
								<td class="editable wi-time" @click="openEditTime(item)">{{ timeRange(item) }}</td>
							<td class="editable wi-duration" @click="openEditTime(item)">{{ formatDuration(elapsed(item)) }}</td>
								<td>
									<NcTextField :model-value="costDraft(item)"
										:success="costStatus[item.id] === 'success'"
										:error="costStatus[item.id] === 'error'"
										style="width: 90px;"
										@update:model-value="(v) => (costDrafts[item.id] = v)"
										@blur="commitCost(item)" />
								</td>
								<td>
									<NcButton variant="tertiary" aria-label="Delete" @click="removeInterval(item)">
										<template #icon><span class="icon-close" /></template>
									</NcButton>
								</td>
							</tr>
					</tbody>
				</table>
				</div>
			</div>
		</div>

		<NcDialog v-if="confirmVisible"
			name="Confirmation required"
			:message="confirmMessage"
			:buttons="[
				{ label: 'Cancel', callback: () => resolveConfirm(false) },
				{ label: 'Confirm', variant: 'error', callback: () => resolveConfirm(true) },
			]" />

		<NcModal v-if="editingItem" @close="editingItem = null">
			<form class="edit-form" @submit.prevent="saveNameDetails">
				<h2>Edit entry</h2>
				<NcTextField v-model="editForm.name" label="Name" />
				<NcTextField v-model="editForm.details" label="Details" />
				<NcButton variant="primary" type="submit">Save</NcButton>
			</form>
		</NcModal>

		<NcModal v-if="editingTimeItem" size="normal" @close="editingTimeItem = null">
			<form class="edit-form" @submit.prevent="saveEditTime">
				<h2>Edit time</h2>
				<NcDateTimePicker v-model="timeForm.start" type="datetime" label="Start" append-to-body />
				<NcDateTimePicker v-model="timeForm.end" type="datetime" label="End" append-to-body />
				<p :class="editDuration > 0 ? 'duration-hint' : 'duration-error'">
					{{ editDuration > 0 ? `Duration: ${formatDuration(editDuration)}` : 'The end must be after the start.' }}
				</p>
				<NcButton variant="primary" :disabled="editDuration <= 0" type="submit">Save</NcButton>
			</form>
		</NcModal>

		<NcModal v-if="manualEntryVisible" size="normal" @close="manualEntryVisible = false">
			<form class="edit-form" @submit.prevent="saveManualEntry">
				<h2>Add entry</h2>
				<NcTextField v-model="manualForm.name" label="What did you work on?" />
				<NcTextField v-model="manualForm.details" label="Details (optional)" />
				<div class="form-row">
					<NcSelect v-model="manualForm.project"
						:options="projects"
						label="name"
						input-label="Project"
						placeholder="No project"
						append-to-body />
					<NcSelect v-model="manualForm.tags"
						:options="tags"
						label="name"
						multiple
						input-label="Tags"
						placeholder="No tags"
						append-to-body />
				</div>
				<div class="form-row">
					<NcDateTimePicker v-model="manualForm.start" type="datetime" label="Start" :clearable="false" append-to-body />
					<NcDateTimePicker v-model="manualForm.end" type="datetime" label="End" :clearable="false" append-to-body />
				</div>
				<p :class="manualDuration > 0 ? 'duration-hint' : 'duration-error'">
					{{ manualDuration > 0 ? `Duration: ${formatDuration(manualDuration)}` : 'The end must be after the start.' }}
				</p>
				<div class="form-actions">
					<NcButton variant="tertiary" @click="manualEntryVisible = false">Cancel</NcButton>
					<NcButton variant="primary" type="submit" :disabled="manualDuration <= 0">Add entry</NcButton>
				</div>
			</form>
		</NcModal>
	</NcAppContent>
</template>

<script>
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcDateTimePicker from '@nextcloud/vue/components/NcDateTimePicker'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { showError } from '@nextcloud/dialogs'
import { apiGet, apiPost } from '../api.js'
import { DATE_RANGE_PRESETS, getPresetRange, startOfDay, endOfDay } from '../dateRangePresets.js'

// mdiChevronDown and mdiChevronRight from Material Design Icons (@mdi/js)
const CHEVRON_DOWN = 'M7.41,8.58L12,13.17L16.59,8.58L18,10L12,16L6,10L7.41,8.58Z'
const CHEVRON_RIGHT = 'M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z'

// Folded groups are a per-browser preference, kept in localStorage as
// "<day label>\u0000<name>" keys. Only the newest ones are kept.
const FOLDED_STORAGE_KEY = 'timetracker.timer.foldedGroups'
const FOLDED_MAX = 500
function readFolded() {
	try {
		const value = JSON.parse(window.localStorage.getItem(FOLDED_STORAGE_KEY) || '[]')
		return Array.isArray(value) ? value.filter((k) => typeof k === 'string') : []
	} catch (e) {
		return []
	}
}
function writeFolded(keys) {
	try {
		window.localStorage.setItem(FOLDED_STORAGE_KEY, JSON.stringify(keys.slice(-FOLDED_MAX)))
	} catch (e) {
		// storage unavailable (private mode, quota): folding still works until reload
	}
}

function pad(n) {
	return String(n).padStart(2, '0')
}
function formatDuration(seconds) {
	seconds = Math.max(0, Math.floor(seconds || 0))
	const h = Math.floor(seconds / 3600)
	const m = Math.floor((seconds % 3600) / 60)
	const s = seconds % 60
	return `${pad(h)}:${pad(m)}:${pad(s)}`
}
// HH:MM in the browser's local time
function formatClock(ts) {
	const d = new Date(ts * 1000)
	return `${pad(d.getHours())}:${pad(d.getMinutes())}`
}
function formatForApi(d) {
	const dd = String(d.getDate()).padStart(2, '0')
	const mm = String(d.getMonth() + 1).padStart(2, '0')
	const yy = String(d.getFullYear()).slice(-2)
	const h = String(d.getHours()).padStart(2, '0')
	const mi = String(d.getMinutes()).padStart(2, '0')
	return `${dd}/${mm}/${yy} ${h}:${mi}`
}

export default {
	name: 'TimerView',
	components: { NcAppContent, NcButton, NcTextField, NcSelect, NcDateTimePicker, NcDialog, NcModal, NcIconSvgWrapper },
	data() {
		const now = new Date()
		const from = new Date(now)
		from.setDate(from.getDate() - 30)
		return {
			chevronDown: CHEVRON_DOWN,
			chevronRight: CHEVRON_RIGHT,
			// groups are unfolded unless listed here
			foldedKeys: readFolded(),
			// the next timer's name, project and tags
			newTimer: { name: '', project: null, tags: [] },
			// the running entry's name while it's being edited
			runningNameDraft: null,
			// a just added entry, highlighted for a moment
			highlightId: null,
			days: {},
			running: [],
			projects: [],
			tags: [],
			rangeFrom: from,
			rangeTo: now,
			presets: DATE_RANGE_PRESETS,
			liveTimerText: '00:00:00',
			nowTs: Math.floor(Date.now() / 1000),
			liveTimerInterval: null,
			editingItem: null,
			editForm: { name: '', details: '' },
			editingTimeItem: null,
			timeForm: { start: null, end: null },
			manualEntryVisible: false,
			manualForm: { name: '', details: '', project: null, tags: [], start: null, end: null },
			costDrafts: {},
			costStatus: {},
			confirmVisible: false,
			confirmMessage: '',
			confirmResolver: null,
		}
	},
	computed: {
		// Keys of the shown groups that can fold (more than one entry)
		foldableKeys() {
			return this.groupedDays.flatMap((day) => day.groups
				.filter((g) => g.children.length > 1)
				.map((g) => this.groupKey(day, g)))
		},
		allFolded() {
			const folded = new Set(this.foldedKeys)
			return this.foldableKeys.length > 0 && this.foldableKeys.every((k) => folded.has(k))
		},
		isRunning() {
			return this.running.length > 0
		},
		// The running entry with its tags from the list; if it started before
		// the shown range, the server's plain entry.
		runningEntry() {
			if (!this.isRunning) return null
			const id = this.running[0].id
			for (const day of Object.values(this.days)) {
				for (const group of Object.values(day)) {
					const found = group.children.find((item) => item.id === id)
					if (found) return found
				}
			}
			return { ...this.running[0], tags: [] }
		},
		// seconds between the edited times
		editDuration() {
			const { start, end } = this.timeForm
			return start && end ? Math.round((end - start) / 1000) : 0
		},
		// seconds between the manual entry's start and end
		manualDuration() {
			const { start, end } = this.manualForm
			return start && end ? Math.round((end - start) / 1000) : 0
		},
		// The server already groups by day and name; order groups by their newest entry.
		groupedDays() {
			return Object.entries(this.days).map(([label, nameGroups]) => {
				const groups = Object.entries(nameGroups).map(([name, group]) => {
					const children = [...group.children].sort((a, b) => b.start - a.start)
					return { name, children }
				})
				groups.sort((a, b) => b.children[0].start - a.children[0].start)
				const entries = groups.flatMap((g) => g.children)
				return { label, groups, entries }
			})
		},
	},
	async mounted() {
		await Promise.all([this.loadWorkIntervals(), this.loadProjects(), this.loadTags()])
	},
	beforeUnmount() {
		clearInterval(this.liveTimerInterval)
		clearTimeout(this.highlightTimeout)
	},
	methods: {
		formatDuration,
		formatClock,
		groupKey(day, group) {
			return `${day.label}\u0000${group.name}`
		},
		isFolded(day, group) {
			return group.children.length > 1 && this.foldedKeys.includes(this.groupKey(day, group))
		},
		visibleChildren(day, group) {
			return this.isFolded(day, group) ? [] : group.children
		},
		toggleFolded(day, group) {
			const key = this.groupKey(day, group)
			this.foldedKeys = this.foldedKeys.includes(key)
				? this.foldedKeys.filter((k) => k !== key)
				: [...this.foldedKeys, key]
			writeFolded(this.foldedKeys)
		},
		setAllFolded(folded) {
			const shown = new Set(this.foldableKeys)
			const others = this.foldedKeys.filter((k) => !shown.has(k))
			this.foldedKeys = folded ? [...others, ...this.foldableKeys] : others
			writeFolded(this.foldedKeys)
		},
		// Seconds of an entry; a running entry counts with its live elapsed time.
		elapsed(item) {
			return Number(item.running) ? Math.max(0, this.nowTs - item.start) : (item.duration || 0)
		},
		timeRange(item) {
			const start = formatClock(item.start)
			return Number(item.running) ? `${start} -` : `${start} - ${formatClock(item.start + (item.duration || 0))}`
		},
		totalOf(items) {
			return items.reduce((sum, item) => sum + this.elapsed(item), 0)
		},
		projectFor(item) {
			return this.projects.find((p) => p.id === item.projectId) || null
		},
		async loadProjects() {
			const data = await apiGet('/projects')
			this.projects = data.Projects || []
		},
		async loadTags() {
			const data = await apiGet('/tags')
			this.tags = data.Tags || []
		},
		applyPreset(key) {
			const range = getPresetRange(key)
			if (!range) return
			this.rangeFrom = range.from
			this.rangeTo = range.to
			this.loadWorkIntervals()
		},
		async loadWorkIntervals() {
			// Query whole days: the picked "to" date includes the full day, so entries
			// started after the page was opened (resume, start bar) show up too.
			const data = await apiGet('/work-intervals', {
				from: Math.floor(startOfDay(this.rangeFrom).getTime() / 1000),
				to: Math.floor(endOfDay(this.rangeTo).getTime() / 1000),
				tzoffset: new Date().getTimezoneOffset(),
			})
			this.days = data.days || {}
			this.running = data.running || []
			this.setupLiveTimer(data.now)
		},
		setupLiveTimer(serverNow) {
			clearInterval(this.liveTimerInterval)
			if (!this.isRunning) return
			const skew = (Date.now() / 1000) - serverNow
			const start = this.running[0].start
			const tick = () => {
				this.nowTs = Math.floor(Date.now() / 1000 - skew)
				this.liveTimerText = formatDuration(this.nowTs - start)
			}
			tick()
			this.liveTimerInterval = setInterval(tick, 1000)
		},
		isRunningItem(item) {
			return Number(item.running) === 1
		},
		// Starts the next timer; a running one is stopped first, keeping its name.
		async startFromBar() {
			const { name, project, tags } = this.newTimer
			if (this.isRunning && !(await this.stopTimer())) return
			if (await this.startTimer(name.trim() || 'no description', project?.id, tags.map((t) => t.id).join(','))) {
				this.newTimer = { name: '', project: null, tags: [] }
			}
		},
		// Saves a changed name of the running entry; false if that failed.
		async renameRunning(reload = true) {
			const name = this.runningNameDraft
			this.runningNameDraft = null
			if (name === null || !this.runningEntry || name.trim() === this.runningEntry.name) return true
			try {
				await apiPost(`/update-work-interval/${this.runningEntry.id}`, { name: name.trim() || 'no description' })
				if (reload) await this.loadWorkIntervals()
				return true
			} catch (e) {
				showError(e.message)
				return false
			}
		},
		// true if the timer started
		async startTimer(name, projectId, tagIds) {
			try {
				await apiPost(`/start-timer/${encodeURIComponent(encodeURIComponent(name))}`, {
					projectId: projectId ?? '',
					tags: tagIds ?? '',
				})
				await this.loadWorkIntervals()
				return true
			} catch (e) {
				showError(e.message)
				return false
			}
		},
		// true if the timer stopped
		async stopTimer() {
			// a name still being edited is saved first
			if (!(await this.renameRunning(false))) return false
			try {
				// "no description": the entry keeps its name
				await apiPost('/stop-timer/no%2520description')
				await this.loadWorkIntervals()
				return true
			} catch (e) {
				showError(e.message)
				return false
			}
		},
		async resume(item) {
			if (this.isRunning && !(await this.stopTimer())) return
			await this.startTimer(item.name, item.projectId, item.tags.map((t) => t.id).join(','))
		},
		openEditNameDetails(item) {
			this.editingItem = item
			this.editForm = { name: item.name, details: item.details || '' }
		},
		async saveNameDetails() {
			try {
				await apiPost(`/update-work-interval/${this.editingItem.id}`, {
					name: this.editForm.name,
					details: this.editForm.details,
				})
				this.editingItem = null
				await this.loadWorkIntervals()
			} catch (e) {
				showError(e.message)
			}
		},
		async updateProject(item, project) {
			try {
				await apiPost(`/update-work-interval/${item.id}`, { projectId: project?.id ?? '' })
				await this.loadWorkIntervals()
			} catch (e) {
				showError(e.message)
			}
		},
		async updateTags(item, tags) {
			try {
				await apiPost(`/update-work-interval/${item.id}`, { tagId: tags.map((t) => t.id ?? t.name).join(',') })
				await this.loadWorkIntervals()
			} catch (e) {
				showError(e.message)
			}
		},
		costDraft(item) {
			return this.costDrafts[item.id] ?? (item.cost / 100).toFixed(2)
		},
		async commitCost(item) {
			const value = this.costDrafts[item.id]
			if (value === undefined) return
			try {
				await apiPost(`/add-cost/${item.id}`, { cost: value })
				this.costStatus[item.id] = 'success'
				setTimeout(() => { this.costStatus[item.id] = null }, 3000)
				await this.loadWorkIntervals()
			} catch (e) {
				this.costStatus[item.id] = 'error'
				showError(e.message)
			}
		},
		// Default times: until now (rounded down to 5 minutes), from the end
		// of today's last finished entry, or one hour.
		openManualEntry() {
			const end = new Date()
			end.setSeconds(0, 0)
			end.setMinutes(end.getMinutes() - end.getMinutes() % 5)
			const todayStart = startOfDay(end).getTime() / 1000
			const lastEnd = Math.max(0, ...this.allEntries()
				.filter((item) => !this.isRunningItem(item) && item.start >= todayStart)
				.map((item) => item.start + (item.duration || 0)))
			const endTs = end.getTime() / 1000
			const start = lastEnd > 0 && lastEnd < endTs ? new Date(lastEnd * 1000) : new Date(end.getTime() - 3600 * 1000)
			this.manualForm = { name: '', details: '', project: null, tags: [], start, end }
			this.manualEntryVisible = true
		},
		allEntries() {
			return Object.values(this.days).flatMap((day) => Object.values(day).flatMap((group) => group.children))
		},
		openEditTime(item) {
			this.editingTimeItem = item
			this.timeForm = {
				start: new Date(item.start * 1000),
				end: new Date((item.start + item.duration) * 1000),
			}
		},
		async saveEditTime() {
			try {
				await apiPost(`/update-work-interval/${this.editingTimeItem.id}`, {
					start: formatForApi(this.timeForm.start),
					end: formatForApi(this.timeForm.end),
					// the offsets on these dates, not today's (#151)
					tzoffset: this.timeForm.start.getTimezoneOffset(),
					tzoffsetEnd: this.timeForm.end.getTimezoneOffset(),
				})
				this.editingTimeItem = null
				await this.loadWorkIntervals()
			} catch (e) {
				showError(e.message)
			}
		},
		async saveManualEntry() {
			const form = this.manualForm
			if (this.manualDuration <= 0) return
			try {
				const before = new Set(this.allEntries().map((item) => item.id))
				await apiPost(`/add-work-interval/${encodeURIComponent(encodeURIComponent(form.name.trim() || 'no description'))}`, {
					start: formatForApi(form.start),
					end: formatForApi(form.end),
					// the offsets on these dates, not today's (#151)
					tzoffset: form.start.getTimezoneOffset(),
					tzoffsetEnd: form.end.getTimezoneOffset(),
					details: form.details,
					projectId: form.project?.id ?? '',
					tagId: form.tags.map((t) => t.id).join(','),
				})
				this.manualEntryVisible = false
				// show the entry's day, even if it's outside the shown range
				if (startOfDay(form.start) < startOfDay(this.rangeFrom)) this.rangeFrom = startOfDay(form.start)
				if (startOfDay(form.start) > startOfDay(this.rangeTo)) this.rangeTo = form.start
				await this.loadWorkIntervals()
				this.highlight(this.allEntries().find((item) => !before.has(item.id))?.id)
			} catch (e) {
				showError(e.message)
			}
		},
		highlight(id) {
			this.highlightId = id ?? null
			clearTimeout(this.highlightTimeout)
			this.highlightTimeout = setTimeout(() => { this.highlightId = null }, 3000)
		},
		confirm(message) {
			this.confirmMessage = message
			this.confirmVisible = true
			return new Promise((resolve) => {
				this.confirmResolver = resolve
			})
		},
		resolveConfirm(value) {
			this.confirmVisible = false
			this.confirmResolver?.(value)
		},
		async removeInterval(item) {
			if (!(await this.confirm(`Are you sure you want to delete "${item.name}"?`))) return
			try {
				await apiPost(`/delete-work-interval/${item.id}`)
				await this.loadWorkIntervals()
			} catch (e) {
				showError(e.message)
			}
		},
	},
}
</script>

<style scoped>
.view-page {
	padding: 50px 20px 20px;
}
.timer-card {
	display: flex;
	align-items: center;
	gap: 12px;
	flex-wrap: wrap;
	padding: 12px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	background-color: var(--color-main-background);
}
.timer-card :deep(button) {
	flex-shrink: 0;
}
.timer-name {
	flex: 1 1 260px;
	min-width: 200px;
}
.timer-select {
	flex: 0 1 200px;
	min-width: 160px;
}
.switch-bar {
	margin-top: 8px;
	border-style: dashed;
}
.running-card {
	border-color: var(--color-primary-element);
	background-color: var(--color-primary-element-light);
}
.running-dot {
	width: 12px;
	height: 12px;
	border-radius: 50%;
	background-color: var(--color-error);
	animation: pulse 1.5s ease-in-out infinite;
}
@keyframes pulse {
	50% { opacity: 0.3; }
}
@media (prefers-reduced-motion: reduce) {
	.running-dot { animation: none; }
}
.running-time {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	line-height: 1.2;
}
.live-timer {
	font-family: monospace;
	font-size: 1.5em;
	font-weight: bold;
	font-variant-numeric: tabular-nums;
}
.running-since {
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
}
.add-entry {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 8px 0 16px;
}
.hint {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}
.running-row td {
	background-color: var(--color-primary-element-light);
}
.running-badge {
	display: inline-block;
	margin-left: 6px;
	padding: 0 8px;
	border-radius: var(--border-radius-pill, 12px);
	background-color: var(--color-primary-element);
	color: var(--color-primary-element-text);
	font-size: 0.8em;
	font-weight: normal;
	line-height: 1.6;
}
.just-added td {
	animation: just-added 3s ease-out;
}
@keyframes just-added {
	0%, 40% { background-color: var(--color-success-hover, var(--color-background-hover)); }
}
.date-range {
	display: flex;
	align-items: center;
	gap: 8px;
	padding-bottom: 20px;
}
.native-select {
	height: 34px;
}
.day-group {
	margin-bottom: 24px;
}
.entity-table {
	width: 100%;
	border-collapse: collapse;
}
.entity-table th,
.entity-table td {
	padding: 8px 12px;
	text-align: left;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}
.day-heading {
	display: flex;
	align-items: baseline;
	gap: 12px;
}
.day-total {
	font-family: monospace;
	font-size: 0.8em;
	color: var(--color-text-maxcontrast);
}
.wi-time,
.wi-duration,
.group-total {
	white-space: nowrap;
	font-variant-numeric: tabular-nums;
}
.table-scroll {
	overflow-x: auto;
}
.group-row td {
	background-color: var(--color-background-dark);
}
.group-toggle {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	margin: 0;
	padding: 2px 8px 2px 0;
	min-height: 0;
	border: none;
	border-radius: var(--border-radius-element, 8px);
	background: transparent;
	color: inherit;
	font: inherit;
	text-align: left;
	cursor: pointer;
}
.group-toggle:hover,
.group-toggle:focus-visible {
	background-color: var(--color-background-hover);
}
/* The wrapper keeps the icon from being a direct child of the button, which
   Nextcloud's global "button > span[class^=icon-]" rule would restyle. */
.group-chevron {
	display: flex;
}
.group-chevron :deep(.icon-vue) {
	min-width: 20px;
	min-height: 20px;
}
.group-name {
	font-weight: bold;
}
.group-count {
	display: inline-block;
	margin-left: 8px;
	padding: 0 8px;
	border-radius: var(--border-radius-pill, 12px);
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 0.85em;
	line-height: 1.6;
}
.group-total {
	font-weight: bold;
}
.in-group td:first-child {
	box-shadow: inset 3px 0 0 var(--color-primary-element-light);
}
.in-group td:nth-child(2) {
	padding-left: 24px;
}
.editable {
	cursor: pointer;
}
.wi-details {
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
}
.edit-form {
	padding: 20px;
	display: flex;
	flex-direction: column;
	gap: 12px;
	min-width: 340px;
}
.form-row {
	display: flex;
	gap: 12px;
	flex-wrap: wrap;
}
.form-row > * {
	flex: 1 1 200px;
}
.duration-hint {
	color: var(--color-text-maxcontrast);
}
.duration-error {
	color: var(--color-error-text, var(--color-error));
}
.form-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
}
</style>
