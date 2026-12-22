/*
 * Status workflow widget
 *
 * Data attributes:
 * - data-control="status-workflow" - enables the widget on an element
 */
;(function () {
    "use strict";

    const {data: getData} = ti.utils

    class StatusWorkflow {
        constructor(element, options) {
            this.el = element
            this.options = options
            this.modalTemplate = this.el.querySelector('[data-status-workflow-modal-template]')
            this.workflowQueue = {}
            this.activeOrder = null

            this.init()
            this.initChannel()
        }

        init() {
        }

        initChannel() {
            if (typeof Broadcast === 'undefined') {
                console.warn('Broadcast is not defined, ensure Broadcast Events extension is set up correctly.')
                return
            }

            (this.options.locations || []).forEach((id) => {
                Broadcast.channel('igniter.order-placed.'+id)
                    .listen('.cart.order-placed', (order) => this.toggleModal(order))
            })
        }

        toggleModal(order) {
            this.workflowQueue[order.id] = order

            if (!this.modalTemplate) {
                console.warn('Order status workflow modal template not found.')
                return
            }

            if (this.activeOrder) {
                // Modal is already open, do not show it again
                return
            }

            const modalSelector = this.options.modalSelector.replace('{id}', order.id)
            if (document.querySelector(modalSelector)) {
                // Modal already exists, dont show it
                return
            }

            const modalHtml = this.modalTemplate.innerHTML.replace(/\{\w+\}/g, (key) => {
                key = key.slice(1, -1).trim()
                return order[key] || key
            })

            this.el.insertAdjacentHTML('afterend', modalHtml)

            const modalEl = document.querySelector(modalSelector)
            ti.on(modalEl, 'click', '[data-status-workflow-control]', (event, target) => this.onControlClick(event, target))
            ti.on(modalEl, 'hidden.bs.modal', (event) => this.onModalHidden(event))
            ti.on(modalEl, 'shown.bs.modal', (event) => this.onModalShown(event))

            bootstrap.Modal.getOrCreateInstance(modalEl, {backdrop: 'static', keyboard: false}).show()

            this.activeOrder = order
            delete this.workflowQueue[order.id]
        }

        onModalHidden(event) {
            const modalEl = event.currentTarget
            const modal = bootstrap.Modal.getInstance(modalEl)
            if (modal) modal.dispose()
            ti.off(modalEl)
            modalEl.remove()

            this.activeOrder = null

            // Trigger next order in the queue if available
            const nextOrderId = Object.keys(this.workflowQueue)[0]
            if (nextOrderId !== undefined) {
                this.toggleModal(this.workflowQueue[nextOrderId])
            }
        }

        onModalShown(event) {
        }

        setButtonsDisabled(modalEl, disabled) {
            modalEl.querySelectorAll('.modal-footer button').forEach((button) => button.disabled = disabled)
        }

        processAction(modalEl, action, data) {
            if (!this.activeOrder) {
                console.warn('No active order to process action on.')
                return
            }

            if (!this.options.actionUrl) {
                console.warn('Action URL is not defined in options.')
                return
            }

            const actionUrl = this.options.actionUrl
                .replace('{action}', action)
                .replace('{id}', this.activeOrder.id)

            ti.request(modalEl, {
                url: actionUrl,
                data: data,
                // Posts to a controller action, not an AJAX handler: blank the handler header
                // so the admin controller runs the action instead of looking up a handler
                headers: {'X-IGNITER-REQUEST-HANDLER': ''},
                success: (data, status, response) => {
                    ti.flashMessage({class: 'success', text: data.message})
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide()
                },
                error: (response, status, error) => {
                    const json = response.responseJSON
                    if (json?.message) {
                        ti.flashMessage({class: 'danger', text: json.message})
                    } else if (json?.X_IGNITER_FLASH_MESSAGES) {
                        json.X_IGNITER_FLASH_MESSAGES.forEach((message) => {
                            ti.flashMessage({class: 'danger', text: message.text})
                        })
                    } else {
                        ti.flashMessage({class: 'danger', text: 'An error occurred while processing the action.'})
                    }
                },
            }).catch(() => {
            }).finally(() => {
                this.setButtonsDisabled(modalEl, false)
            })
        }

        // EVENT HANDLERS
        // ============================

        onControlClick(event, button) {
            const modalEl = button.closest('.modal')

            this.setButtonsDisabled(modalEl, true)

            switch (getData(button, 'status-workflow-control')) {
                case 'accept':
                    this.processAction(modalEl, 'accept', {})
                    break
                case 'delay':
                    this.processAction(modalEl, 'accept', {
                        minutes: getData(button, 'delay-minutes'),
                    })
                    break
                case 'reject':
                    this.processAction(modalEl, 'reject', {
                        reasonCode: getData(button, 'reason-code'),
                    })
                    break
            }
        }
    }

    StatusWorkflow.DEFAULTS = {
        actionUrl: undefined,
        modalSelector: undefined,
        locations: undefined,
    }

    ti.widget('statusWorkflow', StatusWorkflow, {selector: '[data-control="status-workflow"]'})
})();
