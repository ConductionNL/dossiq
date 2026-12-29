import { generateUrl } from '@nextcloud/router'
/**
 * Workflow store module for Dossiq.
 *
 * Manages workflow templates, guard evaluation, transition execution,
 * version management, and automatic action dispatch.
 *
 * Uses the object store (createObjectStore) for CRUD operations on
 * workflowTemplate objects in OpenRegister.
 */
import { defineStore } from 'pinia'
import { moveStepWithin } from '../../utils/flowList.js'
import { labelText } from '../../utils/translatableLabel.js'
import { validateWorkflowGraph } from '../../utils/workflowGraphValidation.js'
import { useEngineTaskStore } from './engineTask.js'
import { useObjectStore } from './object.js'

/**
 * Post the publish of a workflow definition to dossiq's canonical write
 * path.
 *
 * @param {string} templateId UUID of the template to publish.
 * @return {Promise<Response>} The response.
 */
function requestPublish(templateId) {
	return fetch(
		generateUrl(`/apps/dossiq/api/workflow-definitions/${templateId}/publish`),
		{
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				requesttoken: OC.requestToken,
				'OCS-APIREQUEST': 'true',
			},
		},
	)
}

/**
 * Keep the definition a publish answered, or the reason it was refused.
 *
 * @param {object} store The workflow store.
 * @param {Response} response The publish response.
 * @return {Promise<object|null>} The published definition, or null.
 */
async function keepPublishedDefinition(store, response) {
	const body = await response.json().catch(() => null)
	if (!response.ok || !body?.success) {
		store.error =
			body?.error || t('dossiq', 'Could not publish workflow definition')
		return null
	}

	store.currentTemplate = body.definition
	store.validationErrors = []
	return body.definition
}

/**
 * The engine task a createTask action asks for, on the case the transition
 * ran against.
 *
 * @param {object} action The task creation action.
 * @param {object} caseData The case object.
 * @return {object} The engine create payload.
 */
function createTaskPayload(action, caseData) {
	return {
		...taskTexts(action),
		case: caseData.id,
		status: 'available',
		...taskRouting(action),
	}
}

/**
 * The title and description a createTask action gives its task, defaulted.
 *
 * @param {object} action The task creation action.
 * @return {{title: string, description: string}} The texts.
 */
function taskTexts(action) {
	return {
		title: action.title || t('dossiq', 'New task'),
		description: action.description || '',
	}
}

/**
 * The priority and assignee a createTask action gives its task, defaulted.
 * The assignee stays '' rather than null: the engine's create payload drops
 * empty strings and would send a literal "null".
 *
 * @param {object} action The task creation action.
 * @return {{priority: string, assignee: string}} The routing.
 */
function taskRouting(action) {
	return {
		priority: action.priority || 'normal',
		assignee: action.assignee || '',
	}
}

/**
 * The title and description of a new step, defaulted.
 *
 * @param {object} stepData Step properties.
 * @return {{title: string, description: string}} The texts.
 */
function stepTexts(stepData) {
	return {
		title: stepData.title || t('dossiq', 'New step'),
		description: stepData.description || '',
	}
}

/**
 * The role, requirement, checklist and automatic actions of a new step,
 * defaulted.
 *
 * @param {object} stepData Step properties.
 * @return {{assigneeRole: string|null, isRequired: boolean, checklist: Array, automaticActions: Array}} The rules.
 */
function stepRules(stepData) {
	return {
		assigneeRole: stepData.assigneeRole || null,
		isRequired: stepData.isRequired || false,
		checklist: stepData.checklist || [],
		automaticActions: stepData.automaticActions || [],
	}
}

/**
 * Write the steps onto the current template, when there is one.
 *
 * @param {object|null} template The current workflow template.
 * @param {Array} steps The steps.
 */
function writeSteps(template, steps) {
	if (template) {
		template.steps = JSON.stringify(steps)
	}
}

/**
 * Generate a UUID v4.
 *
 * @return {string} A new UUID
 */
function generateUUID() {
	return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
		const r = (Math.random() * 16) | 0
		const v = c === 'x' ? r : (r & 0x3) | 0x8
		return v.toString(16)
	})
}

/**
 * A template with its steps, transitions and node positions stringified.
 *
 * @param {object} templateData The template data to save
 * @return {object} A copy to store
 */
function templateAsText(templateData) {
	const data = { ...templateData }
	for (const field of ['steps', 'transitions', 'nodePositions']) {
		if (typeof data[field] !== 'string') {
			data[field] = JSON.stringify(data[field])
		}
	}
	return data
}

/**
 * The value a `{{case.x.y}}` or `{{transition.x}}` placeholder points at.
 *
 * @param {Array<string>} parts The dotted path split into its parts
 * @param {{caseData: object, transition: object|null}} context The case object and the transition context
 * @return {string|number|object|null|undefined} The value, or null when the root is neither
 */
function placeholderValue(parts, context) {
	const root = placeholderRoot(parts[0], context)
	return parts.slice(1).reduce((value, key) => value?.[key], root)
}

/**
 * The object a placeholder path starts from.
 *
 * @param {string} name `case` or `transition`
 * @param {{caseData: object, transition: object|null}} context The case object and the transition context
 * @return {object|null} The root, or null for another name or no transition
 */
function placeholderRoot(name, context) {
	if (name === 'case') {
		return context.caseData
	}
	return name === 'transition' && context.transition ? context.transition : null
}

/**
 * A new transition with fresh id and defaults for what data leaves out.
 *
 * @param {{fromStatus: string, toStatus: string}} ends UUIDs of the source and the target status
 * @param {object} data Optional transition properties
 * @return {object} The transition
 */
function newTransitionOf(ends, data) {
	const { fromStatus, toStatus } = ends
	return {
		id: generateUUID(),
		fromStatus,
		toStatus,
		label: data.label || '',
		guards: data.guards || [],
		automaticActions: data.automaticActions || [],
		allowedRoles: data.allowedRoles || [],
	}
}

/**
 * The id of each type by its name.
 *
 * @param {Array<object>} types Types with a `name` and an `id`
 * @return {object} The id per name
 */
function idsByName(types) {
	const map = {}
	types.forEach((type) => {
		map[type.name] = type.id
	})
	return map
}

/**
 * The names an import lists under a manifest key that the target lacks.
 *
 * @param {Array<string>|undefined} names The names the import lists
 * @param {object} idByName The target's id per name
 * @return {Array<string>} The missing names
 */
function lacking(names, idByName) {
	return (names || []).filter((name) => !idByName[name])
}

/**
 * The types an import names that the target case type lacks (the export
 * writes the document types too, dossiq#5835; a step that asks for one the
 * target lacks is as broken as a missing status).
 *
 * @param {object} importData The imported JSON data
 * @param {{statusTypes: Array<object>, roleTypes: Array<object>, docTypes: Array<object>|undefined}} targetTypes Status, role and document types of the target
 * @return {object|null} {statusTypes, roleTypes, documentTypes} names, or null when none are missing
 */
function missingTypesOf(importData, targetTypes) {
	const { statusTypes, roleTypes, docTypes } = targetTypes
	const manifest = importData.manifest
	const missing = {
		statusTypes: lacking(manifest?.statusTypes, idsByName(statusTypes)),
		roleTypes: lacking(manifest?.roleTypes, idsByName(roleTypes)),
		documentTypes: lacking(manifest?.documentTypes, idsByName(docTypes || [])),
	}
	const any =
		missing.statusTypes.length
		+ missing.roleTypes.length
		+ missing.documentTypes.length
	return any > 0 ? missing : null
}

/**
 * The imported steps with fresh ids and the names mapped back to UUIDs.
 *
 * @param {Array<object>|undefined} steps The imported steps
 * @param {{statusNameMap: object, roleNameMap: object}} nameMaps Status id and role id per name
 * @return {Array<object>} The steps to store
 */
function importedSteps(steps, nameMaps) {
	const { statusNameMap, roleNameMap } = nameMaps
	return (steps || []).map((s) => ({
		...s,
		id: generateUUID(),
		status: statusNameMap[s.status] || s.status,
		assigneeRole: s.assigneeRole
			? roleNameMap[s.assigneeRole] || s.assigneeRole
			: null,
	}))
}

/**
 * The imported transitions with fresh ids and the names mapped back to UUIDs.
 *
 * @param {Array<object>|undefined} transitions The imported transitions
 * @param {{statusNameMap: object, roleNameMap: object}} nameMaps Status id and role id per name
 * @return {Array<object>} The transitions to store
 */
function importedTransitions(transitions, nameMaps) {
	const { statusNameMap, roleNameMap } = nameMaps
	return (transitions || []).map((t) => ({
		...t,
		id: generateUUID(),
		fromStatus: statusNameMap[t.fromStatus] || t.fromStatus,
		toStatus: statusNameMap[t.toStatus] || t.toStatus,
		allowedRoles: (t.allowedRoles || []).map((r) => roleNameMap[r] || r),
	}))
}

/**
 * The version number after the highest of these versions.
 *
 * @param {Array<object>} versions The versions
 * @return {number} The next version number
 */
function nextVersion(versions) {
	const maxVersion = versions.reduce((max, v) => Math.max(max, v.version || 0), 0)
	return maxVersion + 1
}

/**
 * A new draft copied from a version.
 *
 * @param {object} source The version copied
 * @param {number} version The draft's version number
 * @return {object} The draft to store
 */
function draftOf(source, version) {
	return {
		title: source.title,
		description: source.description,
		caseType: source.caseType,
		version,
		isActive: false,
		isDraft: true,
		steps: source.steps,
		transitions: source.transitions,
		nodePositions: source.nodePositions,
		parentWorkflow: source.parentWorkflow || null,
	}
}

/**
 * The arguments a dispatcher that reads the transition takes.
 *
 * @param {object} action The action definition
 * @param {{caseData: object, transition: object}} context The case and the transition
 * @return {Array} The arguments
 */
function withTransition(action, context) {
	return [action, context.caseData, context.transition]
}

/**
 * The arguments a dispatcher that reads only the case takes.
 *
 * @param {object} action The action definition
 * @param {{caseData: object}} context The case
 * @return {Array} The arguments
 */
function withCase(action, context) {
	return [action, context.caseData]
}

/**
 * The result row of an automatic action that did not run.
 *
 * @param {object} action The action definition
 * @param {string} error Why
 * @return {{action: string, success: boolean, error: string}} The result
 */
function failedAction(action, error) {
	return {
		action: action.type,
		success: false,
		error,
	}
}

// The store action that dispatches each automatic action type, and what it is
// handed. A Map, so a type such as `toString` is unknown rather than found on
// an object's prototype.
const ACTION_DISPATCHERS = new Map([
	['sendEmail', { method: 'dispatchEmailAction', args: withTransition }],
	['createTask', { method: 'dispatchCreateTaskAction', args: withCase }],
	['createSubCase', { method: 'dispatchCreateSubCaseAction', args: withCase }],
	['webhook', { method: 'dispatchWebhookAction', args: withTransition }],
	['setField', { method: 'dispatchSetFieldAction', args: withCase }],
	['notify', { method: 'dispatchNotifyAction', args: withCase }],
])

export const useWorkflowStore = defineStore('workflow', {
	state: () => ({
		/** @type {object|null} Currently loaded workflow template */
		currentTemplate: null,
		/** @type {Array} All versions of the current case type's workflow */
		versions: [],
		/** @type {boolean} Loading state */
		loading: false,
		/** @type {string|null} Error message */
		error: null,
		/** @type {Array} Validation errors for the current template */
		validationErrors: [],
	}),

	getters: {
		/**
		 * Get the active workflow version from loaded versions.
		 *
		 * @param {object} state The store state
		 * @return {object|null} The active version or null
		 */
		activeVersion: (state) => {
			return state.versions.find((v) => v.isActive && !v.isDraft) || null
		},

		/**
		 * Get the draft version from loaded versions.
		 *
		 * @param {object} state The store state
		 * @return {object|null} The draft version or null
		 */
		draftVersion: (state) => {
			return state.versions.find((v) => v.isDraft) || null
		},

		/**
		 * Get parsed steps from current template.
		 *
		 * @param {object} state The store state
		 * @return {Array} Parsed steps array
		 */
		parsedSteps: (state) => {
			if (!state.currentTemplate?.steps) return []
			try {
				return typeof state.currentTemplate.steps === 'string'
					? JSON.parse(state.currentTemplate.steps)
					: state.currentTemplate.steps
			} catch {
				return []
			}
		},

		/**
		 * Get parsed transitions from current template.
		 *
		 * @param {object} state The store state
		 * @return {Array} Parsed transitions array
		 */
		parsedTransitions: (state) => {
			if (!state.currentTemplate?.transitions) return []
			try {
				return typeof state.currentTemplate.transitions === 'string'
					? JSON.parse(state.currentTemplate.transitions)
					: state.currentTemplate.transitions
			} catch {
				return []
			}
		},

		/**
		 * Get parsed node positions from current template.
		 *
		 * @param {object} state The store state
		 * @return {object} Map of status UUID to {x, y}
		 */
		parsedNodePositions: (state) => {
			if (!state.currentTemplate?.nodePositions) return {}
			try {
				return typeof state.currentTemplate.nodePositions === 'string'
					? JSON.parse(state.currentTemplate.nodePositions)
					: state.currentTemplate.nodePositions
			} catch {
				return {}
			}
		},
	},

	actions: {
		/**
		 * Run one template read or write with the loading flag up, the error
		 * cleared before and kept after a failure.
		 *
		 * @param {unknown} fallback What to answer when the work fails
		 * @param {() => Promise<unknown>} work The read or write, answering what to answer
		 * @return {Promise<unknown>} The work's answer, or the fallback
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async whileLoading(fallback, work) {
			this.loading = true
			this.error = null
			try {
				return await work()
			} catch (err) {
				this.error = err.message
				return fallback
			} finally {
				this.loading = false
			}
		},

		/**
		 * List all workflow template versions for a case type.
		 *
		 * @param {string} caseTypeId UUID of the case type
		 * @return {Promise<Array>} Array of workflow templates
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async listVersions(caseTypeId) {
			return this.whileLoading([], async () => {
				const objectStore = useObjectStore()
				const results = await objectStore.fetchCollection(
					'workflowTemplate',
					{
						caseType: caseTypeId,
						_limit: 100,
						_order: { version: 'desc' },
					},
				)
				this.versions = results || []
				return this.versions
			})
		},

		/**
		 * Get a specific workflow template by ID.
		 *
		 * @param {string} templateId UUID of the workflow template
		 * @return {Promise<object|null>} The workflow template or null
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async getTemplate(templateId) {
			return this.whileLoading(null, async () => {
				const objectStore = useObjectStore()
				const template = await objectStore.fetchObject(
					'workflowTemplate',
					templateId,
				)
				this.currentTemplate = template
				return template
			})
		},

		/**
		 * Get the active workflow version for a case type.
		 *
		 * @param {string} caseTypeId UUID of the case type
		 * @return {Promise<object|null>} The active workflow template or null
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async getActiveVersion(caseTypeId) {
			return this.whileLoading(null, async () => {
				const objectStore = useObjectStore()
				const results = await objectStore.fetchCollection(
					'workflowTemplate',
					{
						caseType: caseTypeId,
						isActive: true,
						isDraft: false,
						_limit: 1,
					},
				)
				const active = results && results.length > 0 ? results[0] : null
				return active
			})
		},

		/**
		 * Create a new workflow template for a case type.
		 *
		 * @param {string} caseTypeId UUID of the case type
		 * @param {string} title      Name of the workflow
		 * @return {Promise<object|null>} The created template or null
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async createTemplate(caseTypeId, title) {
			return this.whileLoading(null, async () => {
				const objectStore = useObjectStore()
				const template = await objectStore.saveObject('workflowTemplate', {
					title,
					caseType: caseTypeId,
					version: 1,
					isActive: false,
					isDraft: true,
					steps: '[]',
					transitions: '[]',
					nodePositions: '{}',
				})
				this.currentTemplate = template
				return template
			})
		},

		/**
		 * Save the current workflow template.
		 *
		 * @param {object} templateData The template data to save
		 * @return {Promise<object|null>} The saved template or null
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async saveTemplate(templateData) {
			return this.whileLoading(null, async () => {
				const objectStore = useObjectStore()
				const result = await objectStore.saveObject(
					'workflowTemplate',
					templateAsText(templateData),
				)
				this.currentTemplate = result
				return result
			})
		},

		/**
		 * Delete a workflow template.
		 *
		 * @param {string} templateId UUID of the template
		 * @return {Promise<boolean>} Success
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async deleteTemplate(templateId) {
			return this.whileLoading(false, async () => {
				const objectStore = useObjectStore()
				await objectStore.deleteObject('workflowTemplate', templateId)
				if (this.currentTemplate?.id === templateId) {
					this.currentTemplate = null
				}
				return true
			})
		},

		/**
		 * Publish a draft workflow template, making it the active version.
		 *
		 * Calls the canonical `POST /api/workflow-definitions/{id}/publish`
		 * endpoint (`WorkflowDefinitionController::publish` ->
		 * `WorkflowDefinitionService::publish()`) instead of writing
		 * isDraft/isActive flags directly through the generic object store.
		 * That backend method is the ONLY place that enforces referential
		 * integrity (transitions must reference statuses of the same case
		 * type), freezes role-authorization group ids onto transitions
		 * (ADR-022), atomically deprecates the previously active version, and
		 * pins `caseType.workflowDefinition` — none of which a flag-only
		 * write through `objectStore.saveObject()` would trigger. Client
		 * validation still runs first for fast, itemised feedback; the
		 * backend call remains the authoritative backstop.
		 *
		 * @param {string} templateId UUID of the template to publish
		 * @param {Array} [statusNodes] `statusType` graph nodes for client-side
		 *  validation (see `validateWorkflow`) — defense in depth; the caller
		 *  (`WorkflowTab.vue::publish()`) already validates via the editor's
		 *  `validate()` before invoking this action.
		 *
		 * @return {Promise<object|null>} The published template or null
		 * @spec openspec/specs/visual-workflow-editor/spec.md#requirement-publish-uses-the-canonical-write-path
		 */
		async publishVersion(templateId, statusNodes = []) {
			this.error = null

			// Validate first
			const errors = this.validateWorkflow(statusNodes)
			if (errors.length > 0) {
				this.validationErrors = errors
				this.error = t('dossiq', 'Workflow validation failed')
				return null
			}

			return this.whileLoading(null, async () => {
				const response = await requestPublish(templateId)
				return keepPublishedDefinition(this, response)
			})
		},

		/**
		 * Create a new draft version by copying an existing published version.
		 *
		 * @param {string} sourceTemplateId UUID of the source template
		 * @return {Promise<object|null>} The new draft version or null
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async createDraftFromVersion(sourceTemplateId) {
			return this.whileLoading(null, async () => {
				const objectStore = useObjectStore()
				const source = await objectStore.fetchObject(
					'workflowTemplate',
					sourceTemplateId,
				)
				if (!source) {
					this.error = t('dossiq', 'Source workflow template not found')
					return null
				}

				const draft = await objectStore.saveObject(
					'workflowTemplate',
					draftOf(source, nextVersion(this.versions)),
				)
				this.currentTemplate = draft
				return draft
			})
		},

		// --- Guard Evaluation ---

		/**
		 * Compute available transitions for a case given its data and user roles.
		 *
		 * @param {object} caseData     The case object
		 * @param {Array}  userRoles    Array of role type UUIDs the current user holds
		 * @param {object} workflow     The workflow template (parsed)
		 * @param {Array}  caseTasks    Tasks linked to this case
		 * @param {Array}  caseDocuments Documents linked to this case
		 * @return {Array} Available transitions with guard status
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		computeAvailableTransitions(
			caseData,
			userRoles,
			workflow,
			caseTasks,
			caseDocuments,
		) {
			if (!workflow?.transitions) return []

			const transitions =
				typeof workflow.transitions === 'string'
					? JSON.parse(workflow.transitions)
					: workflow.transitions

			const steps =
				typeof workflow.steps === 'string'
					? JSON.parse(workflow.steps)
					: workflow.steps || []

			const currentStatus = caseData.status

			return transitions
				.filter((t) => t.fromStatus === currentStatus)
				.map((transition) => {
					// Check role access
					const roleAllowed =
						!transition.allowedRoles
						|| transition.allowedRoles.length === 0
						|| transition.allowedRoles.some((r) => userRoles.includes(r))

					if (!roleAllowed) {
						return null // completely hidden
					}

					// Evaluate guards
					const guardResults = this.evaluateGuards(
						transition.guards || [],
						caseData,
						caseTasks,
						caseDocuments,
						steps,
						currentStatus,
					)

					// Check required steps completion
					const requiredStepsResult = this.evaluateRequiredSteps(
						steps,
						currentStatus,
						caseTasks,
					)

					const allGuardsMet =
						guardResults.every((g) => g.met) && requiredStepsResult.met

					const unmetConditions = [
						...guardResults.filter((g) => !g.met).map((g) => g.message),
						...(requiredStepsResult.met
							? []
							: requiredStepsResult.messages),
					]

					return {
						...transition,
						available: allGuardsMet,
						unmetConditions,
					}
				})
				.filter(Boolean)
		},

		/**
		 * Evaluate all guards on a transition.
		 *
		 * @param {Array}  guards        Array of guard definitions
		 * @param {object} caseData      The case object
		 * @param {Array}  caseTasks     Tasks linked to this case
		 * @param {Array}  caseDocuments Documents linked to this case
		 * @param {Array}  steps         Workflow steps
		 * @param {string} currentStatus Current status UUID
		 * @return {Array} Array of {met: boolean, message: string}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		evaluateGuards(
			guards,
			caseData,
			caseTasks,
			caseDocuments,
			steps,
			currentStatus,
		) {
			return guards.map((guard) => {
				switch (guard.type) {
					case 'checklist':
						return this.evaluateChecklistGuard(guard, caseTasks)
					case 'requiredField':
						return this.evaluateRequiredFieldGuard(guard, caseData)
					case 'requiredDocument':
						return this.evaluateRequiredDocumentGuard(
							guard,
							caseDocuments,
						)
					case 'roleGuard':
						// Role guards are handled at the transition level (filter)
						return { met: true, message: '' }
					default:
						return { met: true, message: '' }
				}
			})
		},

		/**
		 * Evaluate a checklist guard by checking if all checklist items are checked.
		 *
		 * @param {object} guard     The checklist guard definition
		 * @param {Array}  caseTasks Tasks linked to the case
		 * @return {object} {met: boolean, message: string}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		evaluateChecklistGuard(guard, caseTasks) {
			// Find tasks with checklists and check completion
			const tasksWithChecklists = caseTasks.filter((task) => {
				if (!task.checklist) return false
				const checklist =
					typeof task.checklist === 'string'
						? JSON.parse(task.checklist)
						: task.checklist
				return checklist.length > 0
			})

			for (const task of tasksWithChecklists) {
				const checklist =
					typeof task.checklist === 'string'
						? JSON.parse(task.checklist)
						: task.checklist
				const unchecked = checklist.filter((item) => !item.checked)
				if (unchecked.length > 0) {
					return {
						met: false,
						message: n(
							'dossiq',
							'{count} checklist item not completed: {items}',
							'{count} checklist items not completed: {items}',
							unchecked.length,
							{
								count: unchecked.length,
								items: unchecked.map((i) => i.label).join(', '),
							},
						),
					}
				}
			}

			return { met: true, message: '' }
		},

		/**
		 * Evaluate a required field guard.
		 *
		 * @param {object} guard    The required field guard definition
		 * @param {object} caseData The case object
		 * @return {object} {met: boolean, message: string}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		evaluateRequiredFieldGuard(guard, caseData) {
			const fieldName = guard.fieldName
			const value = caseData[fieldName]
			if (!value || (typeof value === 'string' && value.trim() === '')) {
				return {
					met: false,
					message: t('dossiq', 'Required field missing: {field}', {
						field: fieldName,
					}),
				}
			}
			return { met: true, message: '' }
		},

		/**
		 * Evaluate a required document guard.
		 *
		 * @param {object} guard         The required document guard definition
		 * @param {Array}  caseDocuments Documents linked to the case
		 * @return {object} {met: boolean, message: string}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		evaluateRequiredDocumentGuard(guard, caseDocuments) {
			const requiredType = guard.documentTypeName
			const hasDocument = caseDocuments.some(
				(doc) =>
					doc.documentType === requiredType || doc.title === requiredType,
			)
			if (!hasDocument) {
				return {
					met: false,
					message: t('dossiq', 'Required document missing: {type}', {
						type: requiredType,
					}),
				}
			}
			return { met: true, message: '' }
		},

		/**
		 * Evaluate whether all required steps for the current status are completed.
		 *
		 * @param {Array}  steps         Workflow steps
		 * @param {string} currentStatus Current status UUID
		 * @param {Array}  caseTasks     Tasks linked to the case
		 * @return {object} {met: boolean, messages: Array<string>}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		evaluateRequiredSteps(steps, currentStatus, caseTasks) {
			const stepsInStatus = steps.filter(
				(s) => s.status === currentStatus && s.isRequired,
			)
			const messages = []

			for (const step of stepsInStatus) {
				const matchingTask = caseTasks.find(
					(t) => t.workflowStepId === step.id,
				)
				if (!matchingTask || matchingTask.status !== 'completed') {
					messages.push(
						t('dossiq', 'Required step not completed: {step}', {
							step: step.title,
						}),
					)
				}
			}

			return {
				met: messages.length === 0,
				messages,
			}
		},

		// --- Automatic Actions ---

		/**
		 * Dispatch all automatic actions for a transition or step.
		 *
		 * @param {Array}  actions    Array of action definitions
		 * @param {object} caseData   The case object
		 * @param {object} transition The transition that triggered the actions
		 * @return {Promise<Array>} Array of {action, success, error} results
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async dispatchActions(actions, caseData, transition) {
			const results = []
			for (const action of actions) {
				results.push(
					await this.dispatchAction(action, { caseData, transition }),
				)
			}
			return results
		},

		/**
		 * Dispatch one automatic action and answer its result row.
		 *
		 * @param {object} action The action definition
		 * @param {{caseData: object, transition: object}} context The case and the transition that triggered it
		 * @return {Promise<{action: string, success: boolean, error?: string}>} The result
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async dispatchAction(action, context) {
			const dispatcher = ACTION_DISPATCHERS.get(action.type)
			if (dispatcher === undefined) {
				return failedAction(action, 'Unknown action type')
			}
			try {
				await this[dispatcher.method](...dispatcher.args(action, context))
				return { action: action.type, success: true }
			} catch (err) {
				console.error(`Workflow action ${action.type} failed:`, err)
				return failedAction(action, err.message)
			}
		},

		/**
		 * Dispatch a sendEmail action via n8n webhook.
		 *
		 * @param {object} action     The email action configuration
		 * @param {object} caseData   The case object
		 * @param {object} transition The transition context
		 * @return {Promise<void>}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async dispatchEmailAction(action, caseData, transition) {
			// Delegate to n8n webhook for email sending
			const webhookUrl =
				action.webhookUrl || '/apps/dossiq/api/workflow/actions/email'
			const body = {
				recipient: action.recipient,
				subject: this.interpolateTemplate(
					action.subject || '',
					caseData,
					transition,
				),
				template: this.interpolateTemplate(
					action.template || '',
					caseData,
					transition,
				),
				caseId: caseData.id,
				caseTitle: caseData.title,
			}

			const response = await fetch(webhookUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					requesttoken: OC.requestToken,
					'OCS-APIREQUEST': 'true',
				},
				body: JSON.stringify(body),
			})

			if (!response.ok) {
				throw new Error(`Email action failed: ${response.statusText}`)
			}
		},

		/**
		 * Dispatch a createTask action.
		 *
		 * @param {object} action   The task creation action
		 * @param {object} caseData The case object
		 * @return {Promise<void>}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async dispatchCreateTaskAction(action, caseData) {
			// The ENGINE, not the register. A task this action creates is
			// the same kind of thing every other dossiq surface now reads,
			// and one written as a `caseTask` object would be invisible to
			// all of them: the case pane, the widgets and the work queue
			// all ask the engine.
			const engineTasks = useEngineTaskStore()
			const created = await engineTasks.create(
				createTaskPayload(action, caseData),
			)

			if (created === null) {
				// LOUD. `dispatchActions` records a per-action result and
				// the caller shows it, so a refused write that returned
				// quietly would be reported as a successful transition
				// with a task nobody ever sees.
				throw new Error(
					engineTasks.error || 'The task engine refused the task',
				)
			}
		},

		/**
		 * Dispatch a createSubCase action.
		 *
		 * @param {object} action   The sub-case creation action
		 * @param {object} caseData The parent case object
		 * @return {Promise<void>}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async dispatchCreateSubCaseAction(action, caseData) {
			const objectStore = useObjectStore()
			await objectStore.saveObject('case', {
				title:
					action.title
					|| t('dossiq', 'Sub-case of {title}', {
						title: caseData.title,
					}),
				caseType: action.caseTypeId,
				parentCase: caseData.id,
				priority: caseData.priority || 'normal',
			})
		},

		/**
		 * Dispatch a webhook action.
		 *
		 * @param {object} action     The webhook action
		 * @param {object} caseData   The case object
		 * @param {object} transition The transition context
		 * @return {Promise<void>}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async dispatchWebhookAction(action, caseData, transition) {
			const controller = new AbortController()
			const timeoutId = setTimeout(() => controller.abort(), 10000)

			try {
				const response = await fetch(action.url, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify({
						caseId: caseData.id,
						caseTitle: caseData.title,
						status: caseData.status,
						transition: transition
							? {
									label: labelText(transition.label),
									fromStatus: transition.fromStatus,
									toStatus: transition.toStatus,
								}
							: null,
					}),
					signal: controller.signal,
				})
				if (!response.ok) {
					throw new Error(`Webhook returned ${response.status}`)
				}
			} finally {
				clearTimeout(timeoutId)
			}
		},

		/**
		 * Dispatch a setField action.
		 *
		 * @param {object} action   The setField action
		 * @param {object} caseData The case object
		 * @return {Promise<void>}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async dispatchSetFieldAction(action, caseData) {
			const objectStore = useObjectStore()
			await objectStore.saveObject('case', {
				...caseData,
				[action.fieldName]: action.value,
			})
		},

		/**
		 * Dispatch a Nextcloud notification action.
		 *
		 * @param {object} action   The notify action
		 * @param {object} caseData The case object
		 * @return {Promise<void>}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async dispatchNotifyAction(action, caseData) {
			// Use Nextcloud OCS notification API
			await fetch(
				'/ocs/v2.php/apps/admin_notifications/api/v1/notifications/admin',
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						requesttoken: OC.requestToken,
						'OCS-APIREQUEST': 'true',
					},
					body: JSON.stringify({
						shortMessage: this.interpolateTemplate(
							action.message || '',
							caseData,
							null,
						),
						longMessage: '',
					}),
				},
			)
		},

		/**
		 * Interpolate template variables in a string.
		 *
		 * @param {string} template   Template string with {{var}} placeholders
		 * @param {object} caseData   The case object
		 * @param {object} transition The transition context (optional)
		 * @return {string} Interpolated string
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		interpolateTemplate(template, caseData, transition) {
			return template.replace(/\{\{(\w+(?:\.\w+)*)\}\}/g, (match, path) => {
				return (
					placeholderValue(path.split('.'), { caseData, transition })
					?? match
				)
			})
		},

		// --- Workflow Validation ---

		/**
		 * Validate the current workflow template against the real engine
		 * constraints (see `src/utils/workflowGraphValidation.js`): missing/
		 * unreachable final status, dangling/duplicate transitions, orphan
		 * nodes, cycles with no exit. Delegates to the pure util so the same
		 * rules are unit-testable without a store/Pinia instance.
		 *
		 * @param {Array} [statusNodes] The `statusType` graph nodes — only the
		 *  component (which loads them) has this list, so callers must pass
		 *  it through; defaults to [] which yields no NO_FINAL_STATUS-style
		 *  findings (nothing to validate against yet).
		 *
		 * @return {Array} Array of {type, code, message} issue objects
		 * @spec openspec/specs/visual-workflow-editor/spec.md#requirement-workflow-editor-validation
		 */
		validateWorkflow(statusNodes = []) {
			return validateWorkflowGraph({
				statusNodes,
				transitions: this.parsedTransitions,
			})
		},

		// --- Import/Export ---

		/**
		 * Export the current workflow template as a portable JSON object.
		 *
		 * @param {object}   template    The workflow template
		 * @param {Array}    statusTypes Status types of the case type
		 * @param {Array}    roleTypes   Role types of the case type
		 * @param {Array}    docTypes    Document types of the case type
		 * @return {object} Portable workflow definition
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		exportWorkflow(template, statusTypes, roleTypes, docTypes) {
			const statusMap = {}
			statusTypes.forEach((s) => {
				statusMap[s.id] = s.name
			})
			const roleMap = {}
			roleTypes.forEach((r) => {
				roleMap[r.id] = r.name
			})
			const docMap = {}
			docTypes.forEach((d) => {
				docMap[d.id] = d.name
			})

			const steps =
				typeof template.steps === 'string'
					? JSON.parse(template.steps)
					: template.steps || []
			const transitions =
				typeof template.transitions === 'string'
					? JSON.parse(template.transitions)
					: template.transitions || []

			// Replace UUIDs with names for portability
			const portableSteps = steps.map((s) => ({
				...s,
				status: statusMap[s.status] || s.status,
				assigneeRole: s.assigneeRole
					? roleMap[s.assigneeRole] || s.assigneeRole
					: null,
			}))

			const portableTransitions = transitions.map((t) => ({
				...t,
				fromStatus: statusMap[t.fromStatus] || t.fromStatus,
				toStatus: statusMap[t.toStatus] || t.toStatus,
				allowedRoles: (t.allowedRoles || []).map((r) => roleMap[r] || r),
			}))

			return {
				// Provenance tag only — nothing in PHP or JS reads or validates
				// `_format`, so it is not a compatibility surface. Renamed with
				// the app id. (Contrast `seriesKey` and
				// `CASES_ON_MAP_KEY`, which OpenRegister UPSERTS on and which are
				// therefore frozen at the old prefix.)
				_format: 'dossiq-workflow-v1',
				title: template.title,
				description: template.description,
				version: template.version,
				steps: portableSteps,
				transitions: portableTransitions,
				nodePositions: template.nodePositions,
				manifest: {
					statusTypes: Object.values(statusMap),
					roleTypes: Object.values(roleMap),
					documentTypes: Object.values(docMap),
				},
			}
		},

		/**
		 * Import a workflow definition and create a new draft version.
		 *
		 * @param {object} importData   The imported JSON data
		 * @param {string} caseTypeId   UUID of the target case type
		 * @param {Array}  statusTypes  Status types of the target case type
		 * @param {Array}  roleTypes    Role types of the target case type
		 * @param {Array}  docTypes     Document types of the target case type
		 * @return {object} {success, template, missingTypes}
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		async importWorkflow(
			importData,
			caseTypeId,
			statusTypes,
			roleTypes,
			docTypes,
		) {
			const missingTypes = missingTypesOf(importData, {
				statusTypes,
				roleTypes,
				docTypes,
			})
			if (missingTypes !== null) {
				return { success: false, missingTypes, template: null }
			}

			const statusNameMap = idsByName(statusTypes)
			const roleNameMap = idsByName(roleTypes)
			const nameMaps = { statusNameMap, roleNameMap }
			const steps = importedSteps(importData.steps, nameMaps)
			const transitions = importedTransitions(importData.transitions, nameMaps)

			const objectStore = useObjectStore()
			const template = await objectStore.saveObject('workflowTemplate', {
				title: importData.title || t('dossiq', 'Imported workflow'),
				description: importData.description || '',
				caseType: caseTypeId,
				version: nextVersion(this.versions),
				isActive: false,
				isDraft: true,
				steps: JSON.stringify(steps),
				transitions: JSON.stringify(transitions),
				nodePositions: importData.nodePositions || '{}',
			})

			this.currentTemplate = template
			return { success: true, template, missingTypes: null }
		},

		/**
		 * Create the types an import named and the case type lacks, on that
		 * case type, so the import can go ahead (dossiq#5835). A new status
		 * type goes after the existing ones; a role or document type carries
		 * its name only, to be completed on the case type page.
		 *
		 * @param {string} caseTypeId   UUID of the target case type
		 * @param {object} missingTypes {statusTypes, roleTypes, documentTypes}, names
		 * @param {number} statusCount  How many status types the case type has
		 * @return {Promise<number>} How many types were created
		 * @spec openspec/specs/workflow-import-export/spec.md
		 */
		async createMissingTypes(caseTypeId, missingTypes, statusCount = 0) {
			const objectStore = useObjectStore()
			const statuses = (missingTypes?.statusTypes || []).map((name, i) => ({
				type: 'statusType',
				data: { name, caseType: caseTypeId, order: statusCount + i + 1 },
			}))
			const named = (type, names) =>
				(names || []).map((name) => ({
					type,
					data: { name, caseType: caseTypeId },
				}))
			const wanted = [
				...statuses,
				...named('roleType', missingTypes?.roleTypes),
				...named('documentType', missingTypes?.documentTypes),
			]
			for (const { type, data } of wanted) {
				await objectStore.saveObject(type, data)
			}
			return wanted.length
		},

		// --- Step/Transition Helpers ---

		/**
		 * Add a step to the current workflow template.
		 *
		 * @param {string} statusId UUID of the status to add the step to
		 * @param {object} stepData Step properties (optional overrides)
		 * @return {object} The new step
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		addStep(statusId, stepData = {}) {
			const steps = [...this.parsedSteps]
			const stepsInStatus = steps.filter((s) => s.status === statusId)
			const newStep = {
				id: generateUUID(),
				...stepTexts(stepData),
				status: statusId,
				order: stepsInStatus.length + 1,
				...stepRules(stepData),
			}
			steps.push(newStep)
			writeSteps(this.currentTemplate, steps)
			return newStep
		},

		/**
		 * Remove a step from the current workflow template.
		 *
		 * @param {string} stepId UUID of the step to remove
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		removeStep(stepId) {
			let steps = [...this.parsedSteps]
			const removed = steps.find((s) => s.id === stepId)
			steps = steps.filter((s) => s.id !== stepId)

			// Recalculate order for remaining steps in the same status
			if (removed) {
				const siblingSteps = steps
					.filter((s) => s.status === removed.status)
					.sort((a, b) => a.order - b.order)
				siblingSteps.forEach((s, i) => {
					s.order = i + 1
				})
			}

			if (this.currentTemplate) {
				this.currentTemplate.steps = JSON.stringify(steps)
			}
		},

		/**
		 * Update a step in the current workflow template.
		 *
		 * @param {string} stepId  UUID of the step to update
		 * @param {object} updates Properties to update
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		updateStep(stepId, updates) {
			const steps = [...this.parsedSteps]
			const index = steps.findIndex((s) => s.id === stepId)
			if (index >= 0) {
				steps[index] = { ...steps[index], ...updates }
				if (this.currentTemplate) {
					this.currentTemplate.steps = JSON.stringify(steps)
				}
			}
		},

		/**
		 * Move a step up or down among the steps of its status. The List view
		 * calls this; the canvas reads the same steps, so it draws the new
		 * order and Save writes one definition with it.
		 *
		 * @param {string} stepId    UUID of the step to move
		 * @param {string} direction `up` or `down`
		 * @return {boolean} Whether the step moved.
		 * @spec openspec/changes/archive/2026-12-03-flow-page-list-beside-canvas/specs/visual-workflow-editor/spec.md#scenario-a-change-in-the-list-is-the-same-change-on-the-canvas
		 */
		moveStep(stepId, direction) {
			const moved = moveStepWithin(this.parsedSteps, stepId, direction)
			if (!moved) {
				return false
			}
			writeSteps(this.currentTemplate, moved)
			return true
		},

		/**
		 * Add a transition to the current workflow template.
		 *
		 * @param {string} fromStatus UUID of the source status
		 * @param {string} toStatus   UUID of the target status
		 * @param {object} data       Optional transition properties
		 * @return {object} The new transition
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		addTransition(fromStatus, toStatus, data = {}) {
			const transitions = [...this.parsedTransitions]
			const newTransition = newTransitionOf({ fromStatus, toStatus }, data)
			transitions.push(newTransition)
			if (this.currentTemplate) {
				this.currentTemplate.transitions = JSON.stringify(transitions)
			}
			return newTransition
		},

		/**
		 * Remove a transition from the current workflow template.
		 *
		 * @param {string} transitionId UUID of the transition to remove
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		removeTransition(transitionId) {
			const transitions = this.parsedTransitions.filter(
				(t) => t.id !== transitionId,
			)
			if (this.currentTemplate) {
				this.currentTemplate.transitions = JSON.stringify(transitions)
			}
		},

		/**
		 * Update a transition in the current workflow template.
		 *
		 * @param {string} transitionId UUID of the transition to update
		 * @param {object} updates      Properties to update
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		updateTransition(transitionId, updates) {
			const transitions = [...this.parsedTransitions]
			const index = transitions.findIndex((t) => t.id === transitionId)
			if (index >= 0) {
				transitions[index] = { ...transitions[index], ...updates }
				if (this.currentTemplate) {
					this.currentTemplate.transitions = JSON.stringify(transitions)
				}
			}
		},

		/**
		 * Update node position on the canvas.
		 *
		 * @param {string} statusId UUID of the status
		 * @param {number} x        X coordinate
		 * @param {number} y        Y coordinate
		 * @spec openspec/specs/workflow-definition-model/spec.md
		 */
		updateNodePosition(statusId, x, y) {
			const positions = { ...this.parsedNodePositions }
			positions[statusId] = { x, y }
			if (this.currentTemplate) {
				this.currentTemplate.nodePositions = JSON.stringify(positions)
			}
		},

		/**
		 * Remove a status node from the working copy of the current workflow
		 * template: drops its steps, its incident transitions (as source or
		 * target) and its node position. Does NOT delete the underlying
		 * `statusType` object itself — the caller (`WorkflowEditor.vue::
		 * onDeleteStatusNode()`) does that via `objectStore.deleteObject()`
		 * after the "at least one final status must remain" guard.
		 *
		 * @param {string} statusId UUID of the status to remove
		 * @spec openspec/specs/visual-workflow-editor/spec.md#requirement-drag-and-drop-workflow-canvas
		 */
		removeStatusNode(statusId) {
			const steps = this.parsedSteps.filter((s) => s.status !== statusId)
			const transitions = this.parsedTransitions.filter(
				(t) => t.fromStatus !== statusId && t.toStatus !== statusId,
			)
			const positions = { ...this.parsedNodePositions }
			delete positions[statusId]

			if (this.currentTemplate) {
				this.currentTemplate.steps = JSON.stringify(steps)
				this.currentTemplate.transitions = JSON.stringify(transitions)
				this.currentTemplate.nodePositions = JSON.stringify(positions)
			}
		},
	},
})
