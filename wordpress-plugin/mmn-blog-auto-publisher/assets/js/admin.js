/**
 * Admin JavaScript for MMN Blog Auto Publisher (v1.2.0)
 * Includes Overwrite Guard, Keyword Image Engine, Bulk Actions & Non-Technical Guide
 */

(function ($) {
  'use strict';

  var isBatchRunning = false;
  var batchStopRequested = false;

  $(document).ready(function () {
    // -------------------------------------------------------------------------
    // User Guide Toggle
    // -------------------------------------------------------------------------
    $('#mmn-btn-toggle-guide').on('click', function () {
      $('#mmn-bap-guide-card').slideToggle(200);
    });

    $('#mmn-btn-close-guide').on('click', function () {
      $('#mmn-bap-guide-card').slideUp(200);
    });

    // -------------------------------------------------------------------------
    // 🔗 1-Click Easy Connect to ANY Google Sheet
    // -------------------------------------------------------------------------
    $('#mmn-bap-btn-quick-connect').on('click', function () {
      var $btn = $(this);
      var sheetUrl = $('#mmn-custom-sheet-url').val().trim();
      if (!sheetUrl) {
        alert('Please enter a Google Sheet URL first.');
        $('#mmn-custom-sheet-url').focus();
        return;
      }

      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Connecting...');
      var $statusBar = $('#mmn-quick-connect-status-bar');
      $statusBar.show().html('<span style="color:#38bdf8;">🔍 Connecting to Google Sheet and reading article rows...</span>');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_quick_connect_sheet',
        nonce: mmnBapData.nonce,
        sheet_url: sheetUrl,
      })
        .done(function (res) {
          $btn.prop('disabled', false).html('<span class="dashicons dashicons-admin-links"></span> 🔗 Connect Sheet');
          if (res.success) {
            var d = res.data;
            var webhookBadge = d.webhook_active
              ? '<span style="color:#10b981; font-weight:700;">✓ Two-Way Live Link Writing: ACTIVE</span>'
              : '<span style="color:#f59e0b; font-weight:600;">⚠️ Webhook not configured yet (Links can be copied via "Put Links to Sheet")</span>';
            $statusBar.html(
              '<div style="background:#f0fdf4; border:1px solid #bbf7d0; padding:8px 12px; border-radius:6px; color:#166534;">' +
              '<strong>🎉 Connected Successfully!</strong> Found <strong>' + (d.count || 0) + ' articles</strong> in sheet (ID: <code>' + d.sheet_id + '</code>). ' +
              webhookBadge +
              '</div>'
            );
            showAlert('Google Sheet connected! ' + (d.count || 0) + ' articles loaded.', 'success');
            setTimeout(function () {
              window.location.reload();
            }, 1500);
          } else {
            $statusBar.html(
              '<div style="background:#fef2f2; border:1px solid #fecaca; padding:8px 12px; border-radius:6px; color:#991b1b;">' +
              '<strong>❌ Connection Issue:</strong> ' + (res.data || 'Failed to read sheet') +
              '<br><small style="color:#b91c1c;">Tip: In your Google Sheet, click Share (top right) -> General Access -> Set to "Anyone with the link can view".</small>' +
              '</div>'
            );
            showAlert('Connection issue: ' + (res.data || 'Failed to read sheet'), 'error');
          }
        })
        .fail(function () {
          $btn.prop('disabled', false).html('<span class="dashicons dashicons-admin-links"></span> 🔗 Connect Sheet');
          $statusBar.html('<div style="color:#ef4444;">❌ Server request failed while connecting to Google Sheet.</div>');
          showAlert('Server request failed during connection test.', 'error');
        });
    });

    // -------------------------------------------------------------------------
    // Sync / Extract from Google Sheet
    // -------------------------------------------------------------------------
    $('#mmn-bap-btn-sync').on('click', function () {
      var $btn = $(this);
      var sheetUrl = $('#mmn-custom-sheet-url').val();
      $btn.prop('disabled', true).text('Extracting...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_sync_sheet',
        nonce: mmnBapData.nonce,
        sheet_url: sheetUrl,
      })
        .done(function (res) {
          if (res.success) {
            showAlert(res.data.message || 'Sync completed successfully.', 'success');
            setTimeout(function () {
              window.location.reload();
            }, 1200);
          } else {
            showAlert('Sync failed: ' + (res.data || 'Unknown error'), 'error');
            $btn.prop('disabled', false).html('<span class="dashicons dashicons-download"></span> 1. Extract to Queue');
          }
        })
        .fail(function () {
          showAlert('Server request failed during sync.', 'error');
          $btn.prop('disabled', false).html('<span class="dashicons dashicons-download"></span> 1. Extract to Queue');
        });
    });

    // -------------------------------------------------------------------------
    // Quick Extract & Go Live Directly (Safe Mode Supported)
    // -------------------------------------------------------------------------
    $('#mmn-btn-sync-and-live').on('click', function () {
      var $btn = $(this);
      var sheetUrl = $('#mmn-custom-sheet-url').val();
      var isSafe = $('#mmn-safe-skip-published').is(':checked');

      var promptMsg = isSafe
        ? 'Extract Google Sheet articles and publish all NEW articles live? (Already published articles will be safely preserved).'
        : '⚠️ WARNING: Safe Mode is OFF! This may overwrite already live posts. Proceed?';

      if (!confirm(promptMsg)) {
        return;
      }

      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> 1/2 Extracting Sheet...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_sync_sheet',
        nonce: mmnBapData.nonce,
        sheet_url: sheetUrl,
      })
        .done(function (res) {
          if (res.success) {
            showAlert((res.data.message || 'Extraction complete') + ' — Starting Live Publisher now...', 'success');
            $btn.html('<span class="dashicons dashicons-controls-play"></span> 2/2 Publishing Live...');
            startBatchRunner();
          } else {
            showAlert('Sync failed: ' + (res.data || 'Unknown error'), 'error');
            $btn.prop('disabled', false).html('<span class="dashicons dashicons-upload"></span> 2. Extract &amp; Publish Live Directly 🚀');
          }
        })
        .fail(function () {
          showAlert('Server request failed during sync.', 'error');
          $btn.prop('disabled', false).html('<span class="dashicons dashicons-upload"></span> 2. Extract &amp; Publish Live Directly 🚀');
        });
    });

    // -------------------------------------------------------------------------
    // Publish Single Item (With Overwrite Guard)
    // -------------------------------------------------------------------------
    $(document).on('click', '.mmn-bap-btn-publish', function () {
      var $btn = $(this);
      var id = $btn.data('id');
      var isLive = $btn.attr('data-is-live') === '1';
      var postTitle = $btn.attr('data-post-title') || $btn.closest('tr').find('.mmn-bap-title-text').text();
      var postUrl = $btn.closest('tr').attr('data-post-url') || '';

      // If already live on site, show overwrite warning confirmation modal
      if (isLive) {
        showOverwriteWarningModal(id, postTitle, postUrl);
        return;
      }

      executePublishSingle(id, false, $btn);
    });

    function executePublishSingle(id, forceOverwrite, $btn) {
      if ($btn) {
        $btn.prop('disabled', true).text('Publishing...');
      }

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_publish_single',
        nonce: mmnBapData.nonce,
        id: id,
        mode: 'publish',
        force_overwrite: forceOverwrite ? 1 : 0,
      })
        .done(function (res) {
          // If server reports already published without force confirmation
          if (res.already_published && res.data) {
            var d = res.data;
            showOverwriteWarningModal(id, d.post_title, d.post_url);
            if ($btn) {
              $btn.prop('disabled', false).text('Re-publish');
            }
            return;
          }

          if (res.success) {
            var data = res.data;
            var $row = $('#mmn-row-' + id);

            $row.attr('data-is-live', '1');
            $row.attr('data-post-url', data.post_url);
            $row.attr('data-post-id', data.post_id);

            $row.find('.mmn-bap-status-pill')
              .removeClass('mmn-bap-status-pending mmn-bap-status-failed mmn-bap-status-draft')
              .addClass('mmn-bap-status-published')
              .text('Published');

            $row.find('.mmn-bap-row-error').remove();

            if (data.image_url) {
              $row.find('td:nth-child(3)').html(
                '<img src="' + data.image_url + '" alt="Banner" style="width:60px; height:34px; object-fit:cover; border-radius:4px; border:1px solid #cbd5e1;">'
              );
            }

            if ($btn) {
              $btn.replaceWith(
                '<a href="' + data.post_url + '" target="_blank" class="button button-small" title="View live post">' +
                '<span class="dashicons dashicons-visibility"></span> View</a>' +
                '<button type="button" class="button button-small mmn-bap-btn-edit" data-id="' + id + '">Edit</button>' +
                '<button type="button" class="button button-small mmn-bap-btn-publish" data-id="' + id + '" data-is-live="1" data-post-title="' + data.post_title + '" title="Re-publish / overwrite">Re-publish</button>'
              );
            }

            showAlert(data.message, 'success');
          } else {
            showAlert('Publish failed: ' + (res.data || 'Unknown error'), 'error');
            if ($btn) {
              $btn.prop('disabled', false).text('Publish Now');
            }
          }
        })
        .fail(function () {
          showAlert('Request failed while publishing.', 'error');
          if ($btn) {
            $btn.prop('disabled', false).text('Publish Now');
          }
        });
    }

    // -------------------------------------------------------------------------
    // Overwrite Warning Modal Handlers
    // -------------------------------------------------------------------------
    function showOverwriteWarningModal(id, title, url) {
      $('#mmn-overwrite-post-title').text(title || 'Article #' + id);
      if (url) {
        $('#mmn-overwrite-post-url').attr('href', url).text(url).show();
      } else {
        $('#mmn-overwrite-post-url').hide();
      }
      $('#mmn-btn-confirm-overwrite').data('id', id);
      $('#mmn-bap-overwrite-modal').fadeIn(150);
    }

    $('#mmn-btn-cancel-overwrite, #mmn-btn-close-overwrite').on('click', function () {
      $('#mmn-bap-overwrite-modal').fadeOut(150);
    });

    $('#mmn-btn-confirm-overwrite').on('click', function () {
      var id = $(this).data('id');
      $('#mmn-bap-overwrite-modal').fadeOut(150);
      var $btn = $('#mmn-row-' + id).find('.mmn-bap-btn-publish');
      executePublishSingle(id, true, $btn);
    });

    // -------------------------------------------------------------------------
    // Batch Publisher Engine (Respects Safe Mode & Specific IDs)
    // -------------------------------------------------------------------------
    $('#mmn-bap-btn-publish-all').on('click', function () {
      if (isBatchRunning) return;
      var isSafe = $('#mmn-safe-skip-published').is(':checked');
      var confirmMsg = isSafe
        ? 'Start batch publishing all pending articles? Already published live articles will be safely preserved.'
        : '⚠️ WARNING: Safe Mode is OFF! All pending articles and matching live articles will be processed. Proceed?';

      if (!confirm(confirmMsg)) return;

      startBatchRunner();
    });

    $('#mmn-bap-progress-stop').on('click', function () {
      batchStopRequested = true;
      $(this).text('Stopping...');
    });

    function startBatchRunner(specificIds) {
      isBatchRunning = true;
      batchStopRequested = false;

      $('#mmn-bap-progress-panel').slideDown();
      $('#mmn-bap-progress-log').empty();
      $('#mmn-bap-btn-publish-all').prop('disabled', true);
      $('#mmn-btn-sync-and-live').prop('disabled', true);
      $('#mmn-btn-bulk-publish').prop('disabled', true);

      var title = (specificIds && specificIds.length)
        ? 'Publishing ' + specificIds.length + ' Selected Articles...'
        : 'Publishing Articles in Batch...';
      $('#mmn-bap-progress-title').text(title);

      runNextBatch(5, specificIds);
    }

    function runNextBatch(limit, specificIds) {
      if (batchStopRequested) {
        logBatch('Batch publishing stopped by user.');
        finishBatch();
        return;
      }

      var isSafe = $('#mmn-safe-skip-published').is(':checked');
      var forceOverwrite = !isSafe;
      var postData = {
        action: 'mmn_bap_publish_batch',
        nonce: mmnBapData.nonce,
        limit: limit,
        mode: 'publish',
        skip_published: isSafe ? 1 : 0,
        force_overwrite: forceOverwrite ? 1 : 0,
      };

      if (specificIds && specificIds.length) {
        postData.ids = specificIds;
      }

      logBatch('Processing batch of ' + limit + ' articles (Safe Mode: ' + (isSafe ? 'ON' : 'OFF - OVERWRITE ACTIVE') + ')...');

      $.post(mmnBapData.ajax_url, postData)
        .done(function (res) {
          if (!res.success || !res.data) {
            logBatch('❌ Batch error: ' + (res.data || 'Unknown error'));
            finishBatch();
            return;
          }

          var d = res.data;
          if (d.results && d.results.length) {
            d.results.forEach(function (r) {
              if (r.skipped) {
                logBatch(r.message || 'ℹ️ Article skipped (already live)');
              } else if (r.success) {
                logBatch('✓ Published: #' + r.post_id + ' (' + (r.status || 'live') + ') ' + (r.post_url || ''));
              } else {
                logBatch('❌ Failed: ' + (r.message || 'Error occurred'));
              }
            });
          }

          var remaining = d.remaining || 0;
          $('#mmn-bap-progress-counts').text(remaining + ' remaining');

          if (remaining > 0 && !batchStopRequested) {
            var nextIds = d.remaining_ids || [];
            setTimeout(function () {
              runNextBatch(limit, nextIds);
            }, 600);
          } else {
            logBatch('🎉 Batch process complete!');
            $('#mmn-bap-progress-bar-fill').css('width', '100%');
            finishBatch();
          }
        })
        .fail(function () {
          logBatch('❌ Server connection lost during batch execution.');
          finishBatch();
        });
    }

    function finishBatch() {
      isBatchRunning = false;
      batchStopRequested = false;
      $('#mmn-bap-progress-stop').text('Close').off('click').on('click', function () {
        $('#mmn-bap-progress-panel').slideUp();
        window.location.reload();
      });
      $('#mmn-bap-btn-publish-all').prop('disabled', false);
      $('#mmn-btn-sync-and-live').prop('disabled', false).html('<span class="dashicons dashicons-upload"></span> 2. Extract &amp; Publish Live Directly 🚀');
      $('#mmn-btn-bulk-publish').prop('disabled', false);
    }

    function logBatch(msg) {
      var $log = $('#mmn-bap-progress-log');
      $log.append('<div>' + msg + '</div>');
      $log.scrollTop($log[0].scrollHeight);
    }

    // -------------------------------------------------------------------------
    // Quick Selection & Bulk Operations (Making & Deleting in Bulk)
    // -------------------------------------------------------------------------
    $('#mmn-btn-select-all-page').on('click', function () {
      $('.mmn-bap-row-cb').prop('checked', true);
      $('#mmn-bap-select-all').prop('checked', true);
      updateBulkSelectedCount();
    });

    $('#mmn-btn-select-pending').on('click', function () {
      $('.mmn-bap-row-cb').prop('checked', false);
      $('.mmn-bap-row-cb[data-status="pending"]').prop('checked', true);
      updateBulkSelectedCount();
    });

    $('#mmn-btn-select-published').on('click', function () {
      $('.mmn-bap-row-cb').prop('checked', false);
      $('.mmn-bap-row-cb[data-status="published"]').prop('checked', true);
      updateBulkSelectedCount();
    });

    $('#mmn-btn-deselect-all').on('click', function () {
      $('.mmn-bap-row-cb').prop('checked', false);
      $('#mmn-bap-select-all').prop('checked', false);
      updateBulkSelectedCount();
    });

    $('#mmn-bap-select-all').on('change', function () {
      var isChecked = $(this).is(':checked');
      $('.mmn-bap-row-cb').prop('checked', isChecked);
      updateBulkSelectedCount();
    });

    $(document).on('change', '.mmn-bap-row-cb', function () {
      updateBulkSelectedCount();
    });

    function getSelectedRowIds() {
      var ids = [];
      $('.mmn-bap-row-cb:checked').each(function () {
        ids.push($(this).val());
      });
      return ids;
    }

    function updateBulkSelectedCount() {
      var count = $('.mmn-bap-row-cb:checked').length;
      $('.mmn-count-val').text(count);
      if (count > 0) {
        $('#mmn-bap-bulk-selected-count').text(count + ' selected').show();
        $('#mmn-bap-bulk-actions-group').css('display', 'flex');
      } else {
        $('#mmn-bap-bulk-selected-count').hide();
        $('#mmn-bap-bulk-actions-group').hide();
      }
    }

    // 🗑️ Delete Selected in Bulk
    $('#mmn-btn-bulk-delete').on('click', function () {
      var ids = getSelectedRowIds();
      if (!ids.length) {
        alert('Please select at least one article to delete.');
        return;
      }
      $('#mmn-bulk-delete-num').text(ids.length);
      $('#mmn-bap-bulk-delete-modal').fadeIn(150);
    });

    $('#mmn-btn-cancel-bulk-delete, #mmn-btn-close-bulk-delete').on('click', function () {
      $('#mmn-bap-bulk-delete-modal').fadeOut(150);
    });

    $('#mmn-btn-confirm-bulk-delete').on('click', function () {
      var ids = getSelectedRowIds();
      if (!ids.length) return;

      var trashWp = $('#mmn-bulk-delete-trash-wp').is(':checked');
      var $btn = $(this);
      $btn.prop('disabled', true).text('Deleting...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_bulk_action',
        nonce: mmnBapData.nonce,
        bulk_action: 'delete',
        ids: ids,
        trash_wp_posts: trashWp ? 1 : 0,
      }).done(function (res) {
        $('#mmn-bap-bulk-delete-modal').fadeOut(150);
        if (res.success) {
          showAlert(res.data, 'success');
          setTimeout(function () {
            window.location.reload();
          }, 900);
        } else {
          alert('Delete failed: ' + res.data);
          $btn.prop('disabled', false).text('🗑️ Yes, Delete Selected');
        }
      }).fail(function () {
        alert('Server communication error during bulk delete.');
        $btn.prop('disabled', false).text('🗑️ Yes, Delete Selected');
      });
    });

    // 📝 More Bulk Actions (Dropdown)
    $('#mmn-bap-btn-bulk-apply').on('click', function () {
      var action = $('#mmn-bap-bulk-action-select').val();
      if (!action) {
        alert('Please choose a bulk action first.');
        return;
      }

      var selectedIds = getSelectedRowIds();
      if (!selectedIds.length) {
        alert('No articles selected.');
        return;
      }

      var $btn = $(this);
      $btn.prop('disabled', true).text('Applying...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_bulk_action',
        nonce: mmnBapData.nonce,
        bulk_action: action,
        ids: selectedIds,
      }).done(function (res) {
        $btn.prop('disabled', false).text('Apply');
        if (res.success) {
          showAlert(res.data || 'Bulk action completed.', 'success');
          setTimeout(function () {
            window.location.reload();
          }, 800);
        } else {
          alert('Bulk action failed: ' + res.data);
        }
      }).fail(function () {
        $btn.prop('disabled', false).text('Apply');
        alert('Server request failed.');
      });
    });

    // -------------------------------------------------------------------------
    // Layout & Spacing Sync Handlers
    // -------------------------------------------------------------------------

    // 1. Single-Item Layout Sync
    $(document).on('click', '.mmn-btn-sync-layout', function () {
      var $btn = $(this);
      var id = $btn.data('id');
      var title = $btn.attr('data-post-title') || 'article';

      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span>');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_sync_layout',
        nonce: mmnBapData.nonce,
        id: id,
      })
        .done(function (res) {
          if (res.success) {
            $btn.prop('disabled', false).html('✓ Synced').css('color', '#10b981');
            showAlert('✅ Layout & typography successfully synced for "' + title + '"!', 'success');
            setTimeout(function () {
              $btn.html('🎨 Sync').css('color', '');
            }, 2500);
          } else {
            $btn.prop('disabled', false).html('🎨 Sync');
            showAlert('Layout sync failed: ' + (res.data || 'Unknown error'), 'error');
          }
        })
        .fail(function () {
          $btn.prop('disabled', false).html('🎨 Sync');
          showAlert('Server request failed during layout sync.', 'error');
        });
    });

    // 2. Bulk Selected Layout Sync Button
    $('#mmn-btn-bulk-sync-layout').on('click', function () {
      var selectedIds = getSelectedRowIds();
      if (!selectedIds.length) {
        alert('Please select at least one article first.');
        return;
      }

      if (!confirm('Re-apply the updated layout, spacing, and typography to the ' + selectedIds.length + ' selected article(s)?')) {
        return;
      }

      var $btn = $(this);
      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Syncing...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_sync_layout',
        nonce: mmnBapData.nonce,
        ids: selectedIds,
      })
        .done(function (res) {
          $btn.prop('disabled', false).html('<span class="dashicons dashicons-layout"></span> 🎨 Sync Layout (<span class="mmn-count-val">' + selectedIds.length + '</span>)');
          if (res.success) {
            showAlert(res.data.message || 'Layout synced successfully for selected articles.', 'success');
            setTimeout(function () {
              window.location.reload();
            }, 1000);
          } else {
            alert('Layout sync failed: ' + (res.data || 'Unknown error'));
          }
        })
        .fail(function () {
          $btn.prop('disabled', false).html('<span class="dashicons dashicons-layout"></span> 🎨 Sync Layout (<span class="mmn-count-val">' + selectedIds.length + '</span>)');
          alert('Server request failed during layout sync.');
        });
    });

    // 3. Sync All Published Articles Layout
    $('#mmn-bap-btn-sync-all-layout').on('click', function () {
      if (!confirm('Re-sync layout & typography across ALL published live articles on the website?\n\nThis updates paragraph spacing, heading margins, and bullet points to match the new design system. Your content, images, and SEO will remain intact.')) {
        return;
      }

      var $btn = $(this);
      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Updating All Layouts...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_sync_layout',
        nonce: mmnBapData.nonce,
        all_published: 1,
      })
        .done(function (res) {
          $btn.prop('disabled', false).html('<span class="dashicons dashicons-layout"></span> 🎨 Sync All Published Layouts');
          if (res.success) {
            showAlert(res.data.message || 'All published layouts successfully updated!', 'success');
            setTimeout(function () {
              window.location.reload();
            }, 1200);
          } else {
            alert('Failed to update layouts: ' + (res.data || 'Unknown error'));
          }
        })
        .fail(function () {
          $btn.prop('disabled', false).html('<span class="dashicons dashicons-layout"></span> 🎨 Sync All Published Layouts');
          alert('Server request failed during layout sync.');
        });
    });

    // -------------------------------------------------------------------------
    // Edit Modal Open & Populate
    // -------------------------------------------------------------------------
    $(document).on('click', '.mmn-bap-btn-edit', function () {
      var id = $(this).data('id');
      var $row = $('#mmn-row-' + id);
      var isLive = $row.attr('data-is-live') === '1';

      $('#mmn-edit-id').val(id);
      $('#mmn-edit-is-live').val(isLive ? '1' : '0');

      if (isLive) {
        $('#mmn-edit-live-notice').show();
        $('#mmn-bap-modal-publish-now').text('⚠️ Overwrite Live Post Now →');
      } else {
        $('#mmn-edit-live-notice').hide();
        $('#mmn-bap-modal-publish-now').text('Save & Publish Now →');
      }

      $.get(mmnBapData.ajax_url, {
        action: 'mmn_bap_get_item',
        nonce: mmnBapData.nonce,
        id: id,
      }).done(function (res) {
        if (res.success) {
          var item = res.data;
          $('#mmn-edit-keyword').val(item.keyword || item.seo_focuskw || '');
          $('#mmn-edit-title').val(item.post_title || item.keyword || '');
          $('#mmn-edit-slug').val(item.post_slug || '');
          $('#mmn-edit-category').val(item.category_id || 1);
          $('#mmn-edit-seo-title').val(item.seo_title || '');
          $('#mmn-edit-seo-metadesc').val(item.seo_metadesc || '');
          $('#mmn-edit-content').val(item.content_html || '');
          $('#mmn-edit-doc-link').attr('href', item.doc_url || '#');
          $('#mmn-edit-post-id').val(item.post_id || '');

          var descLen = (item.seo_metadesc || '').length;
          $('#mmn-metadesc-count').text(descLen);

          // Preview thumbnail if available
          var thumbImg = $row.find('img').attr('src');
          if (thumbImg) {
            $('#mmn-edit-preview-img').attr('src', thumbImg);
            $('#mmn-edit-image-preview').show();
          } else {
            $('#mmn-edit-image-preview').hide();
          }

          $('#mmn-bap-edit-modal').fadeIn(150);
        } else {
          alert('Could not fetch article details: ' + res.data);
        }
      });
    });

    $('#mmn-bap-modal-close, #mmn-bap-modal-cancel').on('click', function () {
      $('#mmn-bap-edit-modal').fadeOut(150);
    });

    $('#mmn-edit-seo-metadesc').on('input', function () {
      $('#mmn-metadesc-count').text($(this).val().length);
    });

    // -------------------------------------------------------------------------
    // Regenerate Banner in Edit Modal
    // -------------------------------------------------------------------------
    $('#mmn-btn-modal-regen-image').on('click', function () {
      var $btn = $(this);
      var queueId = $('#mmn-edit-id').val();
      var postId = $('#mmn-edit-post-id').val();
      var theme = $('#mmn-edit-image-theme').val();

      $btn.prop('disabled', true).text('Generating...');
      $('#mmn-regen-status').text('');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_regenerate_image',
        nonce: mmnBapData.nonce,
        queue_id: queueId,
        post_id: postId,
        theme: theme,
      }).done(function (res) {
        $btn.prop('disabled', false).html('<span class="dashicons dashicons-image-rotate"></span> Regenerate Banner');
        if (res.success) {
          $('#mmn-regen-status').text('✓ Banner created!');
          $('#mmn-edit-preview-img').attr('src', res.data.url);
          $('#mmn-edit-image-preview').fadeIn();
        } else {
          $('#mmn-regen-status').html('<span style="color:#ef4444;">❌ ' + res.data + '</span>');
        }
      }).fail(function () {
        $btn.prop('disabled', false).html('<span class="dashicons dashicons-image-rotate"></span> Regenerate Banner');
        $('#mmn-regen-status').html('<span style="color:#ef4444;">❌ Request failed.</span>');
      });
    });

    // -------------------------------------------------------------------------
    // Save Edit Modal
    // -------------------------------------------------------------------------
    $('#mmn-bap-edit-form').on('submit', function (e) {
      e.preventDefault();
      saveEditModal(false);
    });

    $('#mmn-bap-modal-publish-now').on('click', function () {
      var isLive = $('#mmn-edit-is-live').val() === '1';
      if (isLive && !confirm('This article is currently LIVE on your site. Are you sure you want to overwrite it with these changes?')) {
        return;
      }
      saveEditModal(true);
    });

    function saveEditModal(publishAfter) {
      var formData = $('#mmn-bap-edit-form').serialize();
      var id = $('#mmn-edit-id').val();
      var isLive = $('#mmn-edit-is-live').val() === '1';

      $.post(mmnBapData.ajax_url + '?action=mmn_bap_save_item&nonce=' + mmnBapData.nonce, formData)
        .done(function (res) {
          if (res.success) {
            if (publishAfter) {
              $('#mmn-bap-modal-publish-now').prop('disabled', true).text('Publishing...');
              $.post(mmnBapData.ajax_url, {
                action: 'mmn_bap_publish_single',
                nonce: mmnBapData.nonce,
                id: id,
                mode: 'publish',
                force_overwrite: isLive ? 1 : 0,
                image_theme: $('#mmn-edit-image-theme').val(),
              }).done(function (pubRes) {
                $('#mmn-bap-edit-modal').fadeOut(150);
                if (pubRes.success) {
                  showAlert('Saved and published successfully!', 'success');
                  setTimeout(function () {
                    window.location.reload();
                  }, 1000);
                } else {
                  showAlert('Saved, but publish returned: ' + pubRes.data, 'error');
                }
              });
            } else {
              $('#mmn-bap-edit-modal').fadeOut(150);
              showAlert('Article saved to queue successfully.', 'success');
              setTimeout(function () {
                window.location.reload();
              }, 800);
            }
          } else {
            alert('Save error: ' + (res.data || 'Unknown error'));
          }
        });
    }

    // -------------------------------------------------------------------------
    // ZIP File Ingestion
    // -------------------------------------------------------------------------
    $('#mmn-bap-btn-open-zip').on('click', function () {
      $('#mmn-bap-zip-input').trigger('click');
    });

    $('#mmn-bap-zip-input').on('change', function () {
      var file = this.files[0];
      if (!file) return;

      var formData = new FormData();
      formData.append('action', 'mmn_bap_upload_zip');
      formData.append('nonce', mmnBapData.nonce);
      formData.append('zip_file', file);

      showAlert('Uploading and extracting ZIP files...', 'info');

      $.ajax({
        url: mmnBapData.ajax_url,
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        success: function (res) {
          if (res.success) {
            showAlert(res.data.message || 'ZIP uploaded successfully.', 'success');
            setTimeout(function () {
              window.location.reload();
            }, 1200);
          } else {
            showAlert('ZIP processing failed: ' + (res.data || 'Unknown error'), 'error');
          }
        },
        error: function () {
          showAlert('Failed to upload ZIP file.', 'error');
        },
      });
    });

    // -------------------------------------------------------------------------
    // Settings Form Submit
    // -------------------------------------------------------------------------
    $('#mmn-bap-settings-form').on('submit', function (e) {
      e.preventDefault();
      var $btn = $('#mmn-settings-save-btn');
      $btn.prop('disabled', true).text('Saving...');

      var data = $(this).serialize() + '&action=mmn_bap_save_settings&nonce=' + mmnBapData.nonce;

      $.post(mmnBapData.ajax_url, data)
        .done(function (res) {
          $btn.prop('disabled', false).text('Save Settings');
          if (res.success) {
            $('#mmn-bap-settings-alert').show();
            $('#mmn-bap-settings-msg').text(res.data || 'Settings saved successfully.');
          } else {
            alert('Failed to save settings: ' + res.data);
          }
        })
        .fail(function () {
          $btn.prop('disabled', false).text('Save Settings');
          alert('Server error while saving settings.');
        });
    });

    // -------------------------------------------------------------------------
    // Test Unsplash API Access Key
    // -------------------------------------------------------------------------
    $(document).on('click', '#mmn-btn-test-unsplash', function () {
      var $btn = $(this);
      var key = $('#mmn-settings-unsplash').val().trim();
      var $status = $('#mmn-unsplash-status');
      $btn.prop('disabled', true).text('Testing...');
      $status.html('<span style="color:#64748b;">Contacting Unsplash API...</span>');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_test_unsplash',
        nonce: mmnBapData.nonce,
        key: key,
      }).done(function (res) {
        $btn.prop('disabled', false).text('Test Key');
        if (res.success) {
          $status.html('<span style="color:#16a34a; font-weight:600;">✓ ' + res.data + '</span>');
        } else {
          $status.html('<span style="color:#dc2626; font-weight:600;">✗ ' + (res.data || 'Failed') + '</span>');
        }
      }).fail(function () {
        $btn.prop('disabled', false).text('Test Key');
        $status.html('<span style="color:#dc2626; font-weight:600;">✗ Request failed. Check internet.</span>');
      });
    });

    // -------------------------------------------------------------------------
    // Sync All Published Links to Google Sheet
    // -------------------------------------------------------------------------
    $(document).on('click', '#mmn-bap-btn-sync-sheet-links, #mmn-bap-btn-sidebar-sync-links', function () {
      var $btn = $(this);
      var originalHtml = $btn.html();
      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Syncing Links...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_sync_links_to_sheet',
        nonce: mmnBapData.nonce,
      })
        .done(function (res) {
          $btn.prop('disabled', false).html(originalHtml);
          if (res.success) {
            showAlert(res.data.message || 'Live links synchronized successfully.', 'success');
            setTimeout(function () {
              window.location.reload();
            }, 1800);
          } else {
            var msg = res.data || 'Unknown error';
            showAlert('Live link sync notice: ' + msg, 'error');
            if (confirm(msg + '\n\nWould you like to open Settings now to paste your Webhook URL or view instructions?')) {
              window.location.href = 'admin.php?page=mmn-blog-settings';
            }
          }
        })
        .fail(function () {
          $btn.prop('disabled', false).html(originalHtml);
          showAlert('Server request failed during Google Sheet link synchronization.', 'error');
        });
    });

    // -------------------------------------------------------------------------
    // Export CSV with Live Links
    // -------------------------------------------------------------------------
    $('#mmn-bap-btn-export-csv').on('click', function () {
      if (mmnBapData.export_csv_url) {
        window.location.href = mmnBapData.export_csv_url;
      }
    });

    // -------------------------------------------------------------------------
    // Test Google Sheet Webhook Connection
    // -------------------------------------------------------------------------
    $('#mmn-btn-test-webhook').on('click', function () {
      var $btn = $(this);
      var webhookUrl = $('#mmn-settings-webhook').val();
      if (!webhookUrl) {
        alert('Please enter a Webhook URL first.');
        return;
      }

      $btn.prop('disabled', true).text('Testing...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_test_sheet_webhook',
        nonce: mmnBapData.nonce,
        webhook_url: webhookUrl,
      })
        .done(function (res) {
          $btn.prop('disabled', false).text('🧪 Test Connection');
          if (res.success) {
            alert('✅ ' + (res.data.message || 'Connection verified successfully!'));
          } else {
            alert('❌ ' + (res.data || 'Connection failed.'));
          }
        })
        .fail(function () {
          $btn.prop('disabled', false).text('🧪 Test Connection');
          alert('Server request failed while testing webhook.');
        });
    });

    // -------------------------------------------------------------------------
    // Copy Apps Script Code to Clipboard
    // -------------------------------------------------------------------------
    $('#mmn-btn-copy-script').on('click', function () {
      var $code = $('#mmn-apps-script-code');
      $code.select();
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText($code.val()).then(function () {
          var $btn = $('#mmn-btn-copy-script');
          $btn.text('✓ Copied to Clipboard!');
          setTimeout(function () {
            $btn.text('📋 Copy Apps Script Code');
          }, 2500);
        });
      } else {
        document.execCommand('copy');
        alert('Apps Script code copied to clipboard!');
      }
    });

    function showAlert(msg, type) {
      var $alert = $('#mmn-bap-alert');
      var $msg = $('#mmn-bap-alert-msg');
      $alert.removeClass('notice-success notice-error notice-info');
      $alert.addClass(type === 'success' ? 'notice-success' : (type === 'error' ? 'notice-error' : 'notice-info'));
      $msg.text(msg);
      $alert.slideDown();
      setTimeout(function () {
        $alert.slideUp();
      }, 5000);
    }

    function escapeHtml(str) {
      if (!str) return '';
      return String(str)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
    }

    // -------------------------------------------------------------------------
    // Bulk SEO Metadata Editor
    // -------------------------------------------------------------------------

    // 1. Open Bulk SEO Modal
    $(document).on('click', '#mmn-btn-bulk-edit-seo', function () {
      var selectedIds = getSelectedRowIds();
      if (!selectedIds.length) {
        alert('Please select 1 or more articles using the checkboxes first.');
        return;
      }
      openBulkSeoModal(selectedIds);
    });

    function openBulkSeoModal(selectedIds) {
      $('#mmn-bulk-seo-num').text(selectedIds.length);
      var $tbody = $('#mmn-bulk-seo-tbody');
      $tbody.html('<tr><td colspan="6" style="text-align:center; padding:30px;"><span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Loading SEO metadata for selected articles...</td></tr>');
      $('#mmn-bap-bulk-seo-modal').fadeIn(150);

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_bulk_edit_seo_data',
        nonce: mmnBapData.nonce,
        ids: selectedIds,
      })
        .done(function (res) {
          if (!res.success || !res.data || !res.data.items) {
            $tbody.html('<tr><td colspan="6" style="text-align:center; color:#dc2626; padding:20px;">Failed to load SEO data: ' + (res.data || 'Unknown error') + '</td></tr>');
            return;
          }

          var items = res.data.items;
          $tbody.empty();

          items.forEach(function (it) {
            var titleLen = (it.seo_title || '').length;
            var descLen = (it.seo_metadesc || '').length;

            var titleBadgeClass = (titleLen >= 50 && titleLen <= 60) ? 'mmn-len-ok' : (titleLen > 60 ? 'mmn-len-warn' : 'mmn-len-short');
            var descBadgeClass = (descLen >= 140 && descLen <= 158) ? 'mmn-len-ok' : (descLen > 158 ? 'mmn-len-warn' : 'mmn-len-short');

            var statusBadge = it.is_live
              ? '<span class="mmn-bap-status-pill mmn-bap-status-published" style="font-size:10px; padding:2px 6px;">Live</span>'
              : '<span class="mmn-bap-status-pill mmn-bap-status-pending" style="font-size:10px; padding:2px 6px;">Pending</span>';

            var rowHtml = '<tr class="mmn-bulk-seo-row" data-id="' + it.id + '" data-post-id="' + it.post_id + '" data-smart-title="' + escapeHtml(it.smart_title) + '" data-smart-desc="' + escapeHtml(it.smart_desc) + '">' +
              '<td style="text-align:center; font-weight:700; color:#0284c7;">' + it.sheet_row + '</td>' +
              '<td>' +
                '<strong style="color:#0B1F4A; font-size:13px;">' + escapeHtml(it.keyword) + '</strong>' +
                '<div style="margin-top:4px;">' + statusBadge + '</div>' +
                '<input type="hidden" class="mmn-seo-focuskw" value="' + escapeHtml(it.seo_focuskw || it.keyword) + '">' +
              '</td>' +
              '<td>' +
                '<input type="text" class="mmn-seo-post-title" value="' + escapeHtml(it.post_title) + '" style="width:100%; font-size:12.5px; height:32px;">' +
              '</td>' +
              '<td>' +
                '<div style="position:relative;">' +
                  '<input type="text" class="mmn-seo-title-input" value="' + escapeHtml(it.seo_title) + '" style="width:100%; font-size:12.5px; height:32px; padding-right:55px;">' +
                  '<span class="mmn-char-counter ' + titleBadgeClass + '" style="position:absolute; right:6px; top:6px; font-size:10px; padding:2px 5px; border-radius:4px; font-weight:700;">' + titleLen + '/60</span>' +
                '</div>' +
              '</td>' +
              '<td>' +
                '<div style="position:relative;">' +
                  '<textarea class="mmn-seo-desc-input" rows="2" style="width:100%; font-size:12px; line-height:1.4; padding-right:58px; resize:vertical;">' + escapeHtml(it.seo_metadesc) + '</textarea>' +
                  '<span class="mmn-char-counter ' + descBadgeClass + '" style="position:absolute; right:6px; bottom:8px; font-size:10px; padding:2px 5px; border-radius:4px; font-weight:700;">' + descLen + '/155</span>' +
                '</div>' +
              '</td>' +
              '<td style="text-align:center;">' +
                '<button type="button" class="button button-small mmn-btn-row-autogen" title="Auto-fill Smart SEO for this row" style="padding:2px 6px;">✨</button>' +
              '</td>' +
            '</tr>';

            $tbody.append(rowHtml);
          });
        })
        .fail(function () {
          $tbody.html('<tr><td colspan="6" style="text-align:center; color:#dc2626; padding:20px;">Server request failed while fetching SEO data.</td></tr>');
        });
    }

    // Close Bulk SEO Modal
    $('#mmn-btn-close-bulk-seo, #mmn-btn-cancel-bulk-seo').on('click', function () {
      $('#mmn-bap-bulk-seo-modal').fadeOut(150);
    });

    // Character counter live updates
    $(document).on('input', '.mmn-seo-title-input', function () {
      var len = $(this).val().length;
      var $badge = $(this).siblings('.mmn-char-counter');
      $badge.text(len + '/60');
      $badge.removeClass('mmn-len-ok mmn-len-warn mmn-len-short');
      if (len >= 50 && len <= 60) {
        $badge.addClass('mmn-len-ok');
      } else if (len > 60) {
        $badge.addClass('mmn-len-warn');
      } else {
        $badge.addClass('mmn-len-short');
      }
    });

    $(document).on('input', '.mmn-seo-desc-input', function () {
      var len = $(this).val().length;
      var $badge = $(this).siblings('.mmn-char-counter');
      $badge.text(len + '/155');
      $badge.removeClass('mmn-len-ok mmn-len-warn mmn-len-short');
      if (len >= 140 && len <= 158) {
        $badge.addClass('mmn-len-ok');
      } else if (len > 158) {
        $badge.addClass('mmn-len-warn');
      } else {
        $badge.addClass('mmn-len-short');
      }
    });

    // Row-level Auto-fill button
    $(document).on('click', '.mmn-btn-row-autogen', function () {
      var $tr = $(this).closest('tr');
      var smartTitle = $tr.attr('data-smart-title') || '';
      var smartDesc  = $tr.attr('data-smart-desc') || '';

      if (smartTitle) {
        $tr.find('.mmn-seo-title-input').val(smartTitle).trigger('input');
      }
      if (smartDesc) {
        $tr.find('.mmn-seo-desc-input').val(smartDesc).trigger('input');
      }
    });

    // Modal-level Auto-Generate All button
    $('#mmn-btn-bulk-seo-autogen-all').on('click', function () {
      $('#mmn-bulk-seo-tbody tr.mmn-bulk-seo-row').each(function () {
        var $tr = $(this);
        var smartTitle = $tr.attr('data-smart-title') || '';
        var smartDesc  = $tr.attr('data-smart-desc') || '';
        if (smartTitle) {
          $tr.find('.mmn-seo-title-input').val(smartTitle).trigger('input');
        }
        if (smartDesc) {
          $tr.find('.mmn-seo-desc-input').val(smartDesc).trigger('input');
        }
      });
    });

    // Save All Bulk SEO Changes
    $('#mmn-btn-save-bulk-seo').on('click', function () {
      var items = [];
      $('#mmn-bulk-seo-tbody tr.mmn-bulk-seo-row').each(function () {
        var $tr = $(this);
        var id = parseInt($tr.data('id'), 10);
        if (id) {
          items.push({
            id: id,
            post_title: $tr.find('.mmn-seo-post-title').val(),
            seo_title: $tr.find('.mmn-seo-title-input').val(),
            seo_metadesc: $tr.find('.mmn-seo-desc-input').val(),
            seo_focuskw: $tr.find('.mmn-seo-focuskw').val(),
          });
        }
      });

      if (!items.length) {
        alert('No items to save.');
        return;
      }

      var $btn = $(this);
      $btn.prop('disabled', true).text('Saving SEO & Syncing...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_bulk_save_seo',
        nonce: mmnBapData.nonce,
        items: items,
      })
        .done(function (res) {
          $btn.prop('disabled', false).text('💾 Save & Sync All SEO');
          if (res.success) {
            $('#mmn-bap-bulk-seo-modal').fadeOut(150);
            showAlert(res.data.message || 'SEO updated successfully!', 'success');
            setTimeout(function () {
              window.location.reload();
            }, 1000);
          } else {
            alert('Failed to save SEO: ' + (res.data || 'Unknown error'));
          }
        })
        .fail(function () {
          $btn.prop('disabled', false).text('💾 Save & Sync All SEO');
          alert('Server request failed during bulk SEO update.');
        });
    });

    // Bulk Dropdown: Handle "bulk_edit_seo" & "regen_seo"
    $('#mmn-bap-btn-bulk-apply').on('click', function () {
      var act = $('#mmn-bap-bulk-action-select').val();
      var selectedIds = getSelectedRowIds();
      if (!selectedIds.length) {
        alert('Please select at least one article first.');
        return;
      }

      if (act === 'bulk_sync_docs') {
        openBulkSyncDocsModal(true);
        return;
      }

      if (act === 'bulk_edit_seo') {
        openBulkSeoModal(selectedIds);
        return;
      }

      if (act === 'regen_seo') {
        if (!confirm('Auto-generate and apply smart CTR-optimized SEO Titles & Meta Descriptions for ' + selectedIds.length + ' articles?\n\nThis will update both the queue and any live published posts on the site.')) {
          return;
        }
        var $btn = $(this);
        $btn.prop('disabled', true).text('Generating...');
        $.post(mmnBapData.ajax_url, {
          action: 'mmn_bap_bulk_regen_seo',
          nonce: mmnBapData.nonce,
          ids: selectedIds,
        }).done(function (res) {
          $btn.prop('disabled', false).text('Apply');
          if (res.success) {
            showAlert(res.data.message, 'success');
            setTimeout(function () { window.location.reload(); }, 1200);
          } else {
            alert('Error: ' + (res.data || 'Failed'));
          }
        }).fail(function () {
          $btn.prop('disabled', false).text('Apply');
          alert('Server error during SEO generation.');
        });
        return;
      }
      if (act === 'sync_layout') {
        if (!confirm('Re-sync Elementor Master Layout for ' + selectedIds.length + ' articles?\n\nThis updates TOC, removes SEO details, organizes FAQs into navy accordion cards, and aligns sidebar form.')) {
          return;
        }
        var $btn = $(this);
        $btn.prop('disabled', true).text('Applying Layout...');
        $.post(mmnBapData.ajax_url, {
          action: 'mmn_bap_sync_layout',
          nonce: mmnBapData.nonce,
          ids: selectedIds,
        }).done(function (res) {
          $btn.prop('disabled', false).text('Apply');
          if (res.success) {
            showAlert(res.data.message || 'Layout applied successfully!', 'success');
            setTimeout(function () { window.location.reload(); }, 1200);
          } else {
            alert('Error: ' + (res.data || 'Failed'));
          }
        }).fail(function () {
          $btn.prop('disabled', false).text('Apply');
          alert('Server error during layout sync.');
        });
        return;
      }

      if (act === 'regen_images') {
        if (!confirm('Regenerate featured images for ' + selectedIds.length + ' articles using high-resolution realistic maritime photography?')) {
          return;
        }
        var $btn = $(this);
        $btn.prop('disabled', true).text('Fetching Photos (0/' + selectedIds.length + ')...');

        var totalToProcess = selectedIds.length;
        var batchChunkSize = 2;

        function runBulkRegenBatch(chunkIndex) {
          var chunk = selectedIds.slice(chunkIndex, chunkIndex + batchChunkSize);
          if (!chunk.length) {
            $btn.prop('disabled', false).text('Apply');
            showAlert('Successfully updated realistic photos for ' + totalToProcess + ' articles!', 'success');
            setTimeout(function () { window.location.reload(); }, 1200);
            return;
          }

          $btn.text('Fetching Photos (' + (chunkIndex + 1) + '-' + Math.min(chunkIndex + chunk.length, totalToProcess) + '/' + totalToProcess + ')...');

          $.post(mmnBapData.ajax_url, {
            action: 'mmn_bap_upgrade_realistic_images',
            nonce: mmnBapData.nonce,
            ids: chunk,
            batch_size: chunk.length,
            force_all: 1,
          }).done(function (res) {
            if (res.success) {
              runBulkRegenBatch(chunkIndex + batchChunkSize);
            } else {
              $btn.prop('disabled', false).text('Apply');
              showAlert('Photo update interrupted: ' + (res.data || 'Failed'), 'error');
            }
          }).fail(function () {
            setTimeout(function () {
              runBulkRegenBatch(chunkIndex + batchChunkSize);
            }, 1500);
          });
        }

        runBulkRegenBatch(0);
        return;
      }

    });

    // =========================================================================
    // 📷 Upgrade All Posts to Realistic Maritime Photography (Batch Runner)
    // =========================================================================
    var isPhotoUpgradeRunning = false;
    var photoUpgradeOffset    = 0;
    var photoUpgradeTotal     = 0;
    var photoUpgradeUpdated   = 0;

    $('#mmn-bap-btn-upgrade-realistic-photos').off('click').on('click', function () {
      if (isPhotoUpgradeRunning) return;

      if (!confirm('Upgrade featured images across ALL published blog posts to high-resolution, realistic maritime photography from Unsplash?\n\nThis fetches fresh realistic photos, converts them to lightweight WebP, and updates the post layout in safe background batches.')) {
        return;
      }

      var $btn = $(this);
      isPhotoUpgradeRunning = true;
      photoUpgradeOffset    = 0;
      photoUpgradeTotal     = 0;
      photoUpgradeUpdated   = 0;

      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Upgrading Photos...');
      $('#mmn-photo-upgrade-progress-container').slideDown(200);
      $('#mmn-photo-upgrade-bar').css('width', '4%');
      $('#mmn-photo-upgrade-status').text('Initializing Unsplash realistic photo upgrade...');
      $('#mmn-photo-upgrade-count').text('Starting...');
      $('#mmn-photo-upgrade-log').html('<div>[Init] Starting realistic maritime photography upgrade (Safe batch size: 2)...</div>');

      runPhotoUpgradeBatch(0, 2);
    });

    function runPhotoUpgradeBatch(offset, batchSize) {
      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_upgrade_realistic_images',
        nonce: mmnBapData.nonce,
        offset: offset,
        batch_size: batchSize,
        force_all: 1,
      }).done(function (res) {
        if (!res.success || !res.data) {
          $('#mmn-photo-upgrade-status').html('<span style="color:#dc2626;">Upgrade interrupted.</span>');
          $('#mmn-photo-upgrade-log').append('<div style="color:#dc2626;">❌ Error: ' + (res.data || 'Failed') + '</div>');
          finishPhotoUpgrade();
          return;
        }

        var d = res.data;
        photoUpgradeTotal = d.total || 0;
        photoUpgradeUpdated += (d.updated || 0);

        if (d.results && d.results.length) {
          d.results.forEach(function (r) {
            if (r.success) {
              $('#mmn-photo-upgrade-log').append('<div><span style="color:#16a34a; font-weight:600;">✓ #' + r.id + '</span> ' + r.title + ' &rarr; <span style="color:#0284c7;">' + r.url + '</span></div>');
            } else if (r.skipped) {
              $('#mmn-photo-upgrade-log').append('<div><span style="color:#64748b;">ℹ️ #' + r.id + '</span> ' + r.title + ' (' + r.message + ')</div>');
            } else {
              $('#mmn-photo-upgrade-log').append('<div><span style="color:#dc2626;">❌ #' + r.id + '</span> ' + r.title + ' (' + r.message + ')</div>');
            }
          });
        }

        var nextOffset = d.offset || (offset + batchSize);
        var pct = photoUpgradeTotal > 0 ? Math.min(100, Math.round((nextOffset / photoUpgradeTotal) * 100)) : 100;

        $('#mmn-photo-upgrade-bar').css('width', pct + '%');
        $('#mmn-photo-upgrade-count').text(Math.min(nextOffset, photoUpgradeTotal) + ' / ' + photoUpgradeTotal);
        $('#mmn-photo-upgrade-status').text('Upgraded ' + photoUpgradeUpdated + ' photos (' + Math.min(nextOffset, photoUpgradeTotal) + '/' + photoUpgradeTotal + ' processed)...');

        var $log = $('#mmn-photo-upgrade-log');
        $log.scrollTop($log[0].scrollHeight);

        if (d.has_more) {
          setTimeout(function () {
            runPhotoUpgradeBatch(nextOffset, batchSize);
          }, 350);
        } else {
          $('#mmn-photo-upgrade-bar').css('width', '100%');
          $('#mmn-photo-upgrade-status').html('<span style="color:#16a34a; font-weight:700;">🎉 All articles upgraded to realistic maritime photography! (' + photoUpgradeUpdated + ' photos updated)</span>');
          $('#mmn-photo-upgrade-log').append('<div style="color:#16a34a; font-weight:bold; margin-top:8px;">🎉 Upgrade Complete! Elementor cache flushed.</div>');
          finishPhotoUpgrade(true);
        }
      }).fail(function () {
        $('#mmn-photo-upgrade-log').append('<div style="color:#dc2626;">❌ Network interruption during batch. Retrying in 2 seconds...</div>');
        setTimeout(function () {
          runPhotoUpgradeBatch(offset, batchSize);
        }, 2000);
      });
    }

    function finishPhotoUpgrade(isSuccess) {
      isPhotoUpgradeRunning = false;
      $('#mmn-bap-btn-upgrade-realistic-photos').prop('disabled', false).html('📷 Upgrade All Posts to Realistic Maritime Photography');
      if (isSuccess) {
        showAlert('Successfully upgraded all articles to realistic maritime photography!', 'success');
      }
    }

    // Apply Master Layout to All Published Posts Now (Settings Page)
    $('#mmn-bap-btn-apply-all-layout-settings').on('click', function () {
      if (!confirm('Re-sync Master Layout across ALL published live articles on the website?\n\nThis formats tables, aligns TOC, organizes FAQs into navy accordion cards, and aligns sidebar form.')) {
        return;
      }

      var $btn = $(this);
      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Updating All Layouts...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_sync_layout',
        nonce: mmnBapData.nonce,
        all_published: 1,
      })
        .done(function (res) {
          $btn.prop('disabled', false).html('⚡ Apply Master Layout to All Published Posts Now');
          if (res.success) {
            showAlert(res.data.message || 'All published layouts successfully updated!', 'success');
            setTimeout(function () {
              location.reload();
            }, 1200);
          } else {
            alert('Failed to update layouts: ' + (res.data || 'Unknown error'));
          }
        })
        .fail(function () {
          $btn.prop('disabled', false).html('⚡ Apply Master Layout to All Published Posts Now');
          alert('Server error during layout sync.');
        });
    });


    // =========================================================================
    // Image Studio & Interactive Media Editor Engine
    // =========================================================================
    var activeStudioItemId = null;
    var activeStudioPostId = null;
    var activeStudioTitle  = '';
    var activeStudioImage  = null;

    // 1. Open Image Studio Modal
    $(document).on('click', '.mmn-btn-open-studio', function (e) {
      e.preventDefault();
      var $el = $(this);
      activeStudioItemId = $el.attr('data-id') || null;
      activeStudioPostId = $el.attr('data-post-id') || null;
      activeStudioTitle  = $el.attr('data-title') || 'Merchant Navy Career Guide';
      var keyword        = $el.attr('data-keyword') || activeStudioTitle;
      var existingThumb  = $el.attr('data-thumb') || '';

      $('#mmn-studio-subtitle').text('Editing: ' + activeStudioTitle);
      $('#mmn-overlay-text').val(activeStudioTitle);
      $('#mmn-studio-search-input').val(keyword);
      $('#mmn-bap-studio-modal').fadeIn(180);

      // Reset controls
      $('#mmn-filter-brightness').val(100);
      $('#mmn-filter-brightness-val').text('100%');
      $('#mmn-filter-contrast').val(100);
      $('#mmn-filter-contrast-val').text('100%');
      $('#mmn-filter-vignette').prop('checked', true);

      // Load existing image or run search
      if (existingThumb && existingThumb.indexOf('mmn-featured-') === -1) {
        loadStudioImage(existingThumb);
      } else {
        searchStudioPhotos(keyword || 'cargo ship', $('#mmn-studio-provider-select').val());
      }
    });

    // 2. Close Modal
    $('#mmn-studio-modal-close').on('click', function () {
      $('#mmn-bap-studio-modal').fadeOut(150);
    });

    // 3. Tab Navigation
    $('.mmn-studio-tab-btn').on('click', function () {
      var tab = $(this).attr('data-tab');
      $('.mmn-studio-tab-btn').removeClass('active');
      $(this).addClass('active');
      $('.mmn-studio-tab-content').hide();
      $('#mmn-studio-tab-' + tab).show();
    });

    // 4. Preset Chips
    $('.mmn-studio-chip').on('click', function () {
      var q = $(this).attr('data-query');
      $('#mmn-studio-search-input').val(q);
      searchStudioPhotos(q, $('#mmn-studio-provider-select').val());
    });

    // 5. Search Button
    $('#mmn-studio-btn-search').on('click', function () {
      var q = $('#mmn-studio-search-input').val().trim();
      var prov = $('#mmn-studio-provider-select').val();
      searchStudioPhotos(q || 'cargo ship', prov);
    });

    $('#mmn-studio-search-input').on('keypress', function (e) {
      if (e.which === 13) {
        e.preventDefault();
        $('#mmn-studio-btn-search').click();
      }
    });

    // Search Stock Photos API call
    function searchStudioPhotos(query, provider) {
      var $grid = $('#mmn-studio-search-results');
      $grid.html('<p style="grid-column:1/-1; text-align:center; color:#64748b; font-size:12px; margin:20px 0;"><span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Searching ' + provider + ' for \'' + query + '\'...</p>');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_search_stock_photos',
        nonce: mmnBapData.nonce,
        query: query,
        provider: provider,
      }).done(function (res) {
        if (res.success && res.data.results && res.data.results.length > 0) {
          var html = '';
          $.each(res.data.results, function (idx, item) {
            html += '<div class="mmn-studio-thumb-item" data-full="' + item.full + '" title="' + item.title + '">';
            html += '<img src="' + item.thumb + '" alt="' + item.title + '" loading="lazy">';
            html += '<div class="mmn-studio-thumb-overlay">' + item.title + '</div>';
            html += '</div>';
          });
          $grid.html(html);

          // Click on thumb loads into canvas
          $grid.find('.mmn-studio-thumb-item').on('click', function () {
            var fullUrl = $(this).attr('data-full');
            loadStudioImage(fullUrl);
          });

          // Auto-load first image if canvas is currently blank
          if (!activeStudioImage) {
            loadStudioImage(res.data.results[0].full);
          }
        } else {
          $grid.html('<p style="grid-column:1/-1; text-align:center; color:#ef4444; font-size:12px; margin:20px 0;">No photos found. Try another keyword like \'cargo ship\', \'navigation\', or \'ocean\'.</p>');
        }
      }).fail(function () {
        $grid.html('<p style="grid-column:1/-1; text-align:center; color:#ef4444; font-size:12px; margin:20px 0;">Failed to search stock photos. Check internet connection.</p>');
      });
    }

    // 6. Upload from PC File input
    $('#mmn-studio-dropzone').on('click', function () {
      $('#mmn-studio-file-input').click();
    });

    $('#mmn-studio-file-input').on('change', function (e) {
      var file = e.target.files[0];
      if (file) {
        var reader = new FileReader();
        reader.onload = function (ev) {
          loadStudioImage(ev.target.result);
        };
        reader.readAsDataURL(file);
      }
    });

    // Drag and drop handlers
    $('#mmn-studio-dropzone').on('dragover', function (e) {
      e.preventDefault();
      $(this).css('border-color', '#2563eb').css('background', '#dbeafe');
    });

    $('#mmn-studio-dropzone').on('dragleave drop', function (e) {
      e.preventDefault();
      $(this).css('border-color', '#93c5fd').css('background', '#eff6ff');
      if (e.type === 'drop') {
        var file = e.originalEvent.dataTransfer.files[0];
        if (file) {
          var reader = new FileReader();
          reader.onload = function (ev) {
            loadStudioImage(ev.target.result);
          };
          reader.readAsDataURL(file);
        }
      }
    });

    // 7. Load from direct URL
    $('#mmn-studio-btn-load-url').on('click', function () {
      var url = $('#mmn-studio-url-input').val().trim();
      if (!url) {
        alert('Please enter an image URL.');
        return;
      }
      loadStudioImage(url);
    });

    // 8. Load Image onto Canvas with CORS proxy support
    function loadStudioImage(src) {
      var canvas = document.getElementById('mmn-studio-canvas');
      if (!canvas) return;
      var ctx = canvas.getContext('2d');

      // If data URL, load directly
      if (src.indexOf('data:image') === 0) {
        var img = new Image();
        img.onload = function () {
          activeStudioImage = img;
          redrawStudioCanvas();
        };
        img.src = src;
        return;
      }

      // If remote HTTP URL, fetch via PHP proxy to avoid CORS canvas taint
      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_proxy_image',
        nonce: mmnBapData.nonce,
        url: src,
      }).done(function (res) {
        if (res.success && res.data.data_url) {
          var img = new Image();
          img.onload = function () {
            activeStudioImage = img;
            redrawStudioCanvas();
          };
          img.src = res.data.data_url;
        } else {
          // Direct fallback if proxy fails
          var directImg = new Image();
          directImg.crossOrigin = 'anonymous';
          directImg.onload = function () {
            activeStudioImage = directImg;
            redrawStudioCanvas();
          };
          directImg.src = src;
        }
      }).fail(function () {
        var directImg = new Image();
        directImg.crossOrigin = 'anonymous';
        directImg.onload = function () {
          activeStudioImage = directImg;
          redrawStudioCanvas();
        };
        directImg.src = src;
      });
    }

    // 9. Core Canvas Re-render Engine (1200x630 Native Output)
    function redrawStudioCanvas() {
      var canvas = document.getElementById('mmn-studio-canvas');
      if (!canvas) return;
      var ctx = canvas.getContext('2d');
      var width  = 1200;
      var height = 630;

      ctx.clearRect(0, 0, width, height);

      // Draw Background Image
      if (activeStudioImage) {
        var img = activeStudioImage;
        var b = $('#mmn-filter-brightness').val();
        var c = $('#mmn-filter-contrast').val();

        ctx.filter = 'brightness(' + b + '%) contrast(' + c + '%)';

        // Center cover crop
        var imgRatio = img.width / img.height;
        var canvasRatio = width / height;
        var renderW, renderH, offsetX, offsetY;

        if (imgRatio > canvasRatio) {
          renderH = height;
          renderW = height * imgRatio;
          offsetX = (width - renderW) / 2;
          offsetY = 0;
        } else {
          renderW = width;
          renderH = width / imgRatio;
          offsetX = 0;
          offsetY = (height - renderH) / 2;
        }

        ctx.drawImage(img, offsetX, offsetY, renderW, renderH);
        ctx.filter = 'none';
      } else {
        // Fallback dark gradient
        var grad = ctx.createLinearGradient(0, 0, width, height);
        grad.addColorStop(0, '#0B1F4A');
        grad.addColorStop(1, '#0284c7');
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, width, height);
      }

      // Draw Dark Vignette (Enhances contrast)
      if ($('#mmn-filter-vignette').is(':checked')) {
        var bottomVignette = ctx.createLinearGradient(0, 300, 0, height);
        bottomVignette.addColorStop(0, 'rgba(0, 0, 0, 0)');
        bottomVignette.addColorStop(1, 'rgba(11, 31, 74, 0.75)');
        ctx.fillStyle = bottomVignette;
        ctx.fillRect(0, 300, width, height - 300);

        var topVignette = ctx.createLinearGradient(0, 0, 0, 150);
        topVignette.addColorStop(0, 'rgba(0, 0, 0, 0.45)');
        topVignette.addColorStop(1, 'rgba(0, 0, 0, 0)');
        ctx.fillStyle = topVignette;
        ctx.fillRect(0, 0, width, 150);
      }

      // Draw Custom Text Overlay (Optional)
      if ($('#mmn-text-enabled').is(':checked')) {
        var text = $('#mmn-overlay-text').val().trim();
        if (text) {
          var fontSize = parseInt($('#mmn-text-size').val()) || 42;
          var textColor = $('#mmn-text-color').val() || '#FFFFFF';
          var textPos = $('#mmn-text-pos').val();
          var textBg  = $('#mmn-text-bg').val();

          ctx.font = '700 ' + fontSize + 'px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
          ctx.textAlign = 'left';
          ctx.textBaseline = 'top';

          // Word wrap
          var words = text.split(' ');
          var lines = [];
          var curLine = '';
          var maxTextW = width - 160;

          for (var i = 0; i < words.length; i++) {
            var testLine = curLine ? (curLine + ' ' + words[i]) : words[i];
            var testW = ctx.measureText(testLine).width;
            if (testW > maxTextW && curLine) {
              lines.push(curLine);
              curLine = words[i];
            } else {
              curLine = testLine;
            }
          }
          if (curLine) lines.push(curLine);

          var lineH = fontSize * 1.35;
          var blockH = lines.length * lineH;
          var startY = (textPos === 'top') ? 50 : ((textPos === 'center') ? (height - blockH) / 2 : (height - blockH - 80));

          // Draw backdrop pill
          if (textBg === 'pill') {
            ctx.fillStyle = 'rgba(11, 31, 74, 0.88)';
            ctx.beginPath();
            if (ctx.roundRect) {
              ctx.roundRect(60, startY - 16, width - 120, blockH + 32, 12);
            } else {
              ctx.rect(60, startY - 16, width - 120, blockH + 32);
            }
            ctx.fill();
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.15)';
            ctx.lineWidth = 1.5;
            ctx.stroke();
          }

          // Draw text lines
          ctx.fillStyle = textColor;
          ctx.shadowColor = 'rgba(0, 0, 0, 0.8)';
          ctx.shadowBlur = 8;
          ctx.shadowOffsetX = 2;
          ctx.shadowOffsetY = 2;

          for (var j = 0; j < lines.length; j++) {
            ctx.fillText(lines[j], 80, startY + (j * lineH));
          }

          ctx.shadowColor = 'transparent';
          ctx.shadowBlur = 0;
        }
      }

      // Draw Copyright / Watermark
      if ($('#mmn-watermark-enabled').is(':checked')) {
        var wmText = $('#mmn-watermark-text').val().trim() || '© MyMerchantNavy.com';
        var wmPos  = $('#mmn-watermark-pos').val();
        var wmStyle = $('#mmn-watermark-style').val();
        var wmOp   = parseInt($('#mmn-watermark-opacity').val()) / 100;

        ctx.font = '700 16px "Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
        var textMetrics = ctx.measureText(wmText);
        var textW = textMetrics.width;
        var pillW = textW + 30;
        var pillH = 34;
        var pillX, pillY;

        if (wmPos === 'bottom-left') {
          pillX = 35;
          pillY = height - pillH - 30;
        } else if (wmPos === 'top-right') {
          pillX = width - pillW - 35;
          pillY = 35;
        } else if (wmPos === 'bottom-center') {
          pillX = (width - pillW) / 2;
          pillY = height - pillH - 30;
        } else {
          // bottom-right default
          pillX = width - pillW - 35;
          pillY = height - pillH - 30;
        }

        if (wmStyle === 'pill') {
          ctx.fillStyle = 'rgba(11, 31, 74, ' + (wmOp * 0.9) + ')';
          ctx.beginPath();
          if (ctx.roundRect) {
            ctx.roundRect(pillX, pillY, pillW, pillH, 8);
          } else {
            ctx.rect(pillX, pillY, pillW, pillH);
          }
          ctx.fill();
          ctx.strokeStyle = 'rgba(255, 255, 255, ' + (wmOp * 0.3) + ')';
          ctx.lineWidth = 1;
          ctx.stroke();
        }

        ctx.fillStyle = 'rgba(255, 255, 255, ' + wmOp + ')';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.shadowColor = 'rgba(0,0,0,0.6)';
        ctx.shadowBlur = 4;
        ctx.fillText(wmText, pillX + (pillW / 2), pillY + (pillH / 2));
        ctx.shadowColor = 'transparent';
        ctx.shadowBlur = 0;
      }
    }

    // Live control event bindings
    $('#mmn-watermark-enabled').on('change', function () {
      $('#mmn-watermark-options').toggle($(this).is(':checked'));
      redrawStudioCanvas();
    });

    $('#mmn-text-enabled').on('change', function () {
      $('#mmn-text-options').toggle($(this).is(':checked'));
      redrawStudioCanvas();
    });

    $('#mmn-watermark-text, #mmn-watermark-pos, #mmn-watermark-style').on('input change', redrawStudioCanvas);
    $('#mmn-watermark-opacity').on('input', function () {
      $('#mmn-watermark-opacity-val').text($(this).val() + '%');
      redrawStudioCanvas();
    });

    $('#mmn-overlay-text, #mmn-text-pos, #mmn-text-size, #mmn-text-color, #mmn-text-bg').on('input change', redrawStudioCanvas);

    $('#mmn-filter-brightness').on('input', function () {
      $('#mmn-filter-brightness-val').text($(this).val() + '%');
      redrawStudioCanvas();
    });

    $('#mmn-filter-contrast').on('input', function () {
      $('#mmn-filter-contrast-val').text($(this).val() + '%');
      redrawStudioCanvas();
    });

    $('#mmn-filter-vignette').on('change', redrawStudioCanvas);

    // 10. Save & Set as Featured Image
    $('#mmn-studio-btn-save-featured').on('click', function () {
      var canvas = document.getElementById('mmn-studio-canvas');
      if (!canvas) return;

      var $btn = $(this);
      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Saving Featured Image...');
      $('#mmn-studio-status-msg').hide();

      var dataUrl = canvas.toDataURL('image/jpeg', 0.92);

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_save_studio_image',
        nonce: mmnBapData.nonce,
        item_id: activeStudioItemId,
        post_id: activeStudioPostId,
        title: activeStudioTitle,
        image_data: dataUrl,
      }).done(function (res) {
        $btn.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> <span>Save &amp; Set as Featured Image</span>');
        if (res.success) {
          $('#mmn-studio-status-msg').css('color', '#10b981').text('✓ ' + (res.data.message || 'Saved successfully!')).fadeIn(200);

          // Update row thumbnail in dashboard table live
          if (activeStudioItemId) {
            var $row = $('#mmn-row-' + activeStudioItemId);
            if ($row.length && res.data.url) {
              $row.find('img').attr('src', res.data.url);
              $row.find('.mmn-btn-open-studio').attr('data-thumb', res.data.url);
            }
          }

          setTimeout(function () {
            $('#mmn-bap-studio-modal').fadeOut(200);
            showAlert('Featured image updated successfully for \'' + activeStudioTitle + '\'', 'success');
          }, 1000);
        } else {
          $('#mmn-studio-status-msg').css('color', '#ef4444').text('Error: ' + (res.data || 'Failed to save image')).fadeIn(200);
        }
      }).fail(function () {
        $btn.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> <span>Save &amp; Set as Featured Image</span>');
        $('#mmn-studio-status-msg').css('color', '#ef4444').text('Server error while saving image.').fadeIn(200);
      });
    });

    // 11. Download JPEG to PC
    $('#mmn-studio-btn-download-jpg').on('click', function () {
      var canvas = document.getElementById('mmn-studio-canvas');
      if (!canvas) return;
      var cleanSlug = activeStudioTitle.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
      var a = document.createElement('a');
      a.download = 'maritime-' + (cleanSlug || 'featured-image') + '.jpg';
      a.href = canvas.toDataURL('image/jpeg', 0.95);
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
    });


    // =========================================================================
    // 📤 1. MODAL: Put Live Links to Google Sheet
    // =========================================================================
    var cachedSyncData = null;

    function copyTextToClipboard(text, successCallback) {
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(function () {
          if (successCallback) successCallback();
        }).catch(function () {
          fallbackCopyText(text, successCallback);
        });
      } else {
        fallbackCopyText(text, successCallback);
      }
    }

    function fallbackCopyText(text, successCallback) {
      var textArea = document.createElement('textarea');
      textArea.value = text;
      textArea.style.position = 'fixed';
      textArea.style.left = '-999999px';
      textArea.style.top = '-999999px';
      document.body.appendChild(textArea);
      textArea.focus();
      textArea.select();
      try {
        document.execCommand('copy');
        if (successCallback) successCallback();
      } catch (err) {
        alert('Could not auto-copy. Please select and copy manually.');
      }
      document.body.removeChild(textArea);
    }

    // Open Modal
    $(document).on('click', '#mmn-btn-open-sync-sheet, #mmn-bap-btn-sync-sheet-links, #mmn-bap-btn-sidebar-sync-links', function (e) {
      e.preventDefault();
      $('#mmn-bap-modal-sync-sheet').fadeIn(200);
      loadLiveLinksData();
    });

    // Close Modals
    $(document).on('click', '.mmn-bap-modal-close', function () {
      $('#mmn-bap-modal-sync-sheet').fadeOut(200);
      $('#mmn-bap-modal-bulk-push').fadeOut(200);
    });

    $(document).on('click', '#mmn-bap-modal-sync-sheet, #mmn-bap-modal-bulk-push', function (e) {
      if (e.target === this) {
        $(this).fadeOut(200);
      }
    });

    // Tabs inside Sync Modal
    $(document).on('click', '.mmn-sync-tab-btn', function () {
      $('.mmn-sync-tab-btn').removeClass('active').css({
        'color': '#64748b',
        'border-bottom-color': 'transparent'
      });
      $(this).addClass('active').css({
        'color': '#0B1F4A',
        'border-bottom-color': '#0284c7'
      });
      var tabId = $(this).data('tab');
      $('.mmn-sync-tab-content').hide();
      $('#mmn-sync-' + tabId).fadeIn(150);
    });

    function loadLiveLinksData() {
      $('#mmn-live-links-preview-tbody').html('<tr><td colspan="4" style="text-align:center; padding:20px; color:#64748b;"><span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Fetching live links from database...</td></tr>');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_get_live_links_data',
        nonce: mmnBapData.nonce
      }).done(function (res) {
        if (!res.success || !res.data) {
          $('#mmn-live-links-preview-tbody').html('<tr><td colspan="4" style="text-align:center; padding:20px; color:#ef4444;">Failed to load live links data.</td></tr>');
          return;
        }

        cachedSyncData = res.data;
        $('#mmn-sync-modal-live-count').text(res.data.published_count + ' / ' + res.data.total_items);
        $('#mmn-preview-count').text(res.data.published_count);
        if (res.data.webhook_url) {
          $('#mmn-modal-webhook-input').val(res.data.webhook_url);
        }

        renderLiveLinksTable(res.data.items);
      }).fail(function () {
        $('#mmn-live-links-preview-tbody').html('<tr><td colspan="4" style="text-align:center; padding:20px; color:#ef4444;">Server error while fetching live links.</td></tr>');
      });
    }

    function renderLiveLinksTable(items) {
      if (!items || !items.length) {
        $('#mmn-live-links-preview-tbody').html('<tr><td colspan="4" style="text-align:center; padding:20px; color:#64748b;">No live links found.</td></tr>');
        return;
      }

      var html = '';
      items.forEach(function (it) {
        if (it.url) {
          html += '<tr>' +
            '<td style="font-weight:700; color:#475569;">Row ' + it.sheet_row + '</td>' +
            '<td><strong>' + escapeHtml(it.keyword) + '</strong></td>' +
            '<td><a href="' + escapeHtml(it.url) + '" target="_blank" style="color:#0284c7; text-decoration:none;">' + escapeHtml(it.url) + ' ↗</a></td>' +
            '<td style="text-align:center;">' +
              '<button type="button" class="button button-small mmn-btn-copy-single-link" data-url="' + escapeHtml(it.url) + '" title="Copy Link"><span class="dashicons dashicons-clipboard"></span> Copy</button>' +
            '</td>' +
          '</tr>';
        }
      });

      if (!html) {
        html = '<tr><td colspan="4" style="text-align:center; padding:20px; color:#64748b;">No live links yet. Publish some articles first!</td></tr>';
      }

      $('#mmn-live-links-preview-tbody').html(html);
    }

    // Filter preview table in real time
    $(document).on('input', '#mmn-filter-live-links', function () {
      var query = $(this).val().toLowerCase();
      $('#mmn-live-links-preview-tbody tr').each(function () {
        var text = $(this).text().toLowerCase();
        $(this).toggle(text.indexOf(query) > -1);
      });
    });

    // 1-Click Copy "Website Links" Column (exact sheet alignment)
    $(document).on('click', '#mmn-btn-copy-links-column', function () {
      if (!cachedSyncData || !cachedSyncData.column_text) {
        showAlert('No live links data available yet.', 'error');
        return;
      }

      copyTextToClipboard(cachedSyncData.column_text, function () {
        $('#mmn-copy-status-msg').fadeIn(200);
        setTimeout(function () {
          $('#mmn-copy-status-msg').fadeOut(400);
        }, 3500);
        showAlert('✓ Copied all live links! Go to your Google Sheet, click cell E2 (under "Website Links"), and press Ctrl+V (or Cmd+V) to paste all links at once!', 'success');
      });
    });

    // Copy TSV table
    $(document).on('click', '#mmn-btn-copy-tsv-table', function () {
      if (!cachedSyncData || !cachedSyncData.tsv_text) {
        showAlert('No live links data available.', 'error');
        return;
      }
      copyTextToClipboard(cachedSyncData.tsv_text, function () {
        showAlert('✓ Copied Keyword + Live Link table to clipboard!', 'success');
      });
    });

    // Copy single link
    $(document).on('click', '.mmn-btn-copy-single-link', function () {
      var url = $(this).data('url');
      if (url) {
        copyTextToClipboard(url, function () {
          showAlert('✓ Link copied: ' + url, 'success');
        });
      }
    });

    // Copy Apps Script template
    $(document).on('click', '#mmn-btn-copy-apps-script', function () {
      if (!cachedSyncData || !cachedSyncData.apps_script) {
        showAlert('Apps Script template not loaded.', 'error');
        return;
      }
      copyTextToClipboard(cachedSyncData.apps_script, function () {
        $('#mmn-apps-script-copy-msg').fadeIn(200);
        setTimeout(function () {
          $('#mmn-apps-script-copy-msg').fadeOut(400);
        }, 3000);
        showAlert('✓ Apps Script code copied to clipboard!', 'success');
      });
    });

    // Save Webhook URL inside modal
    $(document).on('click', '#mmn-btn-save-modal-webhook', function () {
      var url = $('#mmn-modal-webhook-input').val().trim();
      var $btn = $(this);
      $btn.prop('disabled', true).text('Saving...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_save_sheet_webhook',
        nonce: mmnBapData.nonce,
        webhook_url: url
      }).done(function (res) {
        $btn.prop('disabled', false).text('Save Webhook');
        if (res.success) {
          $('#mmn-modal-webhook-status').css('color', '#16a34a').text('✓ ' + res.data.message).fadeIn(200);
        } else {
          $('#mmn-modal-webhook-status').css('color', '#ef4444').text('Error saving webhook.').fadeIn(200);
        }
      }).fail(function () {
        $btn.prop('disabled', false).text('Save Webhook');
        $('#mmn-modal-webhook-status').css('color', '#ef4444').text('Server error.').fadeIn(200);
      });
    });

    // Test Webhook Connection inside modal
    $(document).on('click', '#mmn-btn-test-modal-webhook', function () {
      var url = $('#mmn-modal-webhook-input').val().trim();
      if (!url) {
        alert('Please enter a Webhook URL first.');
        return;
      }
      var $btn = $(this);
      $btn.prop('disabled', true).text('Testing...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_test_sheet_webhook',
        nonce: mmnBapData.nonce,
        webhook_url: url
      }).done(function (res) {
        $btn.prop('disabled', false).text('Test Connection');
        if (res.success) {
          $('#mmn-modal-webhook-status').css('color', '#16a34a').text('✓ ' + (res.data.message || 'Webhook connected successfully!')).fadeIn(200);
        } else {
          $('#mmn-modal-webhook-status').css('color', '#ef4444').text('❌ ' + (res.data || 'Connection failed.')).fadeIn(200);
        }
      }).fail(function () {
        $btn.prop('disabled', false).text('Test Connection');
        $('#mmn-modal-webhook-status').css('color', '#ef4444').text('❌ Server request failed.').fadeIn(200);
      });
    });

    // Trigger Webhook Push directly
    $(document).on('click', '#mmn-btn-trigger-webhook-push', function () {
      var $btn = $(this);
      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Pushing to Google Sheet...');
      $('#mmn-webhook-push-log-box').show();
      $('#mmn-webhook-push-log-content').html('<div>[1/2] Connecting to Google Apps Script Webhook...</div>');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_sync_links_to_sheet',
        nonce: mmnBapData.nonce
      }).done(function (res) {
        $btn.prop('disabled', false).html('<span class="dashicons dashicons-upload"></span> 🚀 Push All Live Links Directly to Google Sheet Now');
        if (res.success) {
          $('#mmn-webhook-push-log-content').append('<div style="color:#4ade80;">[2/2] ✓ ' + (res.data.message || 'Links pushed successfully!') + '</div>');
          showAlert(res.data.message || 'Links synchronized to Google Sheet successfully!', 'success');
        } else {
          $('#mmn-webhook-push-log-content').append('<div style="color:#f87171;">[2/2] ❌ Error: ' + (res.data || 'Failed to push') + '</div>');
          showAlert('Webhook push notice: ' + res.data, 'error');
        }
      }).fail(function () {
        $btn.prop('disabled', false).html('<span class="dashicons dashicons-upload"></span> 🚀 Push All Live Links Directly to Google Sheet Now');
        $('#mmn-webhook-push-log-content').append('<div style="color:#f87171;">❌ Server connection error during Webhook push.</div>');
      });
    });

    // =========================================================================
    // 🚀 2. MODAL: Bulk Push Blogs to Blog Page
    // =========================================================================
    var isModalBatchRunning = false;
    var modalBatchStopRequested = false;

    // Open Bulk Push Modal
    $(document).on('click', '#mmn-btn-open-bulk-push', function (e) {
      e.preventDefault();
      openBulkPushModal(false);
    });

    // Push Selected Button in Bulk Bar
    $(document).on('click', '#mmn-btn-bulk-publish', function (e) {
      e.preventDefault();
      var selectedIds = getSelectedQueueIds();
      if (!selectedIds.length) {
        showAlert('Please select at least one article to push.', 'warning');
        return;
      }
      openBulkPushModal(true);
    });

    function openBulkPushModal(forceSelectedScope) {
      var selectedIds = getSelectedQueueIds();
      $('.mmn-push-selected-count').text(selectedIds.length);

      if (forceSelectedScope && selectedIds.length > 0) {
        $('input[name="mmn_push_scope"][value="selected"]').prop('checked', true);
      } else if (selectedIds.length > 0) {
        $('input[name="mmn_push_scope"][value="selected"]').prop('checked', true);
      } else {
        $('input[name="mmn_push_scope"][value="pending_failed"]').prop('checked', true);
      }

      // Reset panels
      $('#mmn-bulk-push-config-form').show();
      $('#mmn-bulk-push-running-panel').hide();
      $('#mmn-bulk-push-complete-banner').hide();
      $('#mmn-btn-bulk-push-stop').hide();
      $('#mmn-bap-modal-bulk-push').fadeIn(200);
    }

    // Select All Failed / Retry Rows
    $(document).on('click', '#mmn-btn-select-failed', function () {
      $('.mmn-bap-row-cb').prop('checked', false);
      $('.mmn-bap-row-cb[data-status="failed"]').prop('checked', true);
      updateBulkSelectedCount();
    });

    function getSelectedQueueIds() {
      var ids = [];
      $('.mmn-bap-row-cb:checked').each(function () {
        var id = parseInt($(this).val(), 10);
        if (id) ids.push(id);
      });
      return ids;
    }

    // Start Bulk Push Execution
    $(document).on('click', '#mmn-btn-start-bulk-push', function () {
      if (isModalBatchRunning) return;

      var scope = $('input[name="mmn_push_scope"]:checked').val() || 'pending_failed';
      var mode = $('#mmn-bulk-push-mode').val() || 'publish';
      var overwriteChoice = $('#mmn-bulk-push-overwrite').val() || 'safe';
      var forceOverwrite = (overwriteChoice === 'overwrite');
      var isSafe = !forceOverwrite;

      var specificIds = [];
      if (scope === 'selected') {
        specificIds = getSelectedQueueIds();
        if (!specificIds.length) {
          showAlert('Please select at least one article or choose another scope.', 'warning');
          return;
        }
      }

      // Switch to running view
      isModalBatchRunning = true;
      modalBatchStopRequested = false;
      $('#mmn-bulk-push-config-form').hide();
      $('#mmn-bulk-push-running-panel').show();
      $('#mmn-btn-bulk-push-stop').show();
      $('#mmn-bulk-push-complete-banner').hide();
      $('#mmn-bulk-push-progressbar').css('width', '5%');
      $('#mmn-bulk-push-log').html('<div>[Init] Starting bulk push (Scope: ' + scope + ', Mode: ' + mode + ', Overwrite: ' + (forceOverwrite ? 'ON' : 'OFF') + ')...</div>');

      runModalBatchStep(5, specificIds, scope, mode, forceOverwrite, isSafe, 0, 0);
    });

    function runModalBatchStep(limit, specificIds, scope, mode, forceOverwrite, isSafe, processedTotal, totalItems) {
      if (modalBatchStopRequested) {
        logModalPush('Batch stopped by user.');
        finishModalBatch();
        return;
      }

      var postData = {
        action: 'mmn_bap_publish_batch',
        nonce: mmnBapData.nonce,
        limit: limit,
        mode: mode,
        skip_published: isSafe ? 1 : 0,
        force_overwrite: forceOverwrite ? 1 : 0,
        scope: scope
      };

      if (specificIds && specificIds.length) {
        postData.ids = specificIds;
      }

      logModalPush('Processing batch chunk of ' + limit + ' articles...');

      $.post(mmnBapData.ajax_url, postData).done(function (res) {
        if (!res.success || !res.data) {
          logModalPush('❌ Error: ' + (res.data || 'Unknown error occurred'));
          finishModalBatch();
          return;
        }

        var d = res.data;
        if (d.results && d.results.length) {
          d.results.forEach(function (r) {
            if (r.skipped) {
              logModalPush('ℹ️ ' + (r.message || 'Article skipped (already live)'));
            } else if (r.success) {
              logModalPush('<span style="color:#4ade80;">✓ Published: #' + r.post_id + '</span> &mdash; <a href="' + (r.post_url || '') + '" target="_blank" style="color:#38bdf8; text-decoration:none;">' + (r.post_url || '') + ' ↗</a>');
            } else {
              logModalPush('<span style="color:#f87171;">❌ Failed: ' + (r.message || 'Error') + '</span>');
            }
          });
          processedTotal += d.results.length;
        }

        var remaining = d.remaining || 0;
        if (!totalItems) {
          totalItems = processedTotal + remaining;
        }

        var pct = totalItems > 0 ? Math.min(100, Math.round((processedTotal / totalItems) * 100)) : 100;
        $('#mmn-bulk-push-progressbar').css('width', pct + '%');
        $('#mmn-bulk-push-count-badge').text(processedTotal + ' / ' + totalItems);

        if (remaining > 0 && !modalBatchStopRequested) {
          var nextIds = d.remaining_ids || [];
          setTimeout(function () {
            runModalBatchStep(limit, nextIds, scope, mode, forceOverwrite, isSafe, processedTotal, totalItems);
          }, 500);
        } else {
          logModalPush('<span style="color:#4ade80; font-weight:bold;">🎉 All articles processed! Elementor cache flushed.</span>');
          $('#mmn-bulk-push-progressbar').css('width', '100%');
          finishModalBatch(true);
        }
      }).fail(function () {
        logModalPush('❌ Server connection lost during batch push.');
        finishModalBatch();
      });
    }

    function logModalPush(msg) {
      var $log = $('#mmn-bulk-push-log');
      $log.append('<div>' + msg + '</div>');
      $log.scrollTop($log[0].scrollHeight);
    }

    function finishModalBatch(isCompleted) {
      isModalBatchRunning = false;
      modalBatchStopRequested = false;
      $('#mmn-btn-bulk-push-stop').hide();
      if (isCompleted) {
        $('#mmn-bulk-push-complete-banner').fadeIn(200);
      }
    }

    // Stop process
    $(document).on('click', '#mmn-btn-bulk-push-stop', function () {
      modalBatchStopRequested = true;
      $(this).prop('disabled', true).text('Stopping...');
    });

    // =========================================================================
    // ⚡ 3. Bulk Optimize Media Library to WebP & AVIF
    // =========================================================================
    var isBulkImageOptRunning = false;
    var bulkOptProcessedIds = [];
    var bulkOptTotalSavings = 0;
    var bulkOptTotalProcessed = 0;

    $('#mmn-btn-bulk-optimize-images').on('click', function () {
      if (isBulkImageOptRunning) return;

      if (!confirm('Start bulk optimization of existing media library images to WebP & AVIF?\n\nThis will compress JPEG/PNG images down to lightweight WebP (~30-60 KB) and AVIF, saving massive bandwidth and boosting page speed.')) {
        return;
      }

      var $btn = $(this);
      isBulkImageOptRunning = true;
      bulkOptProcessedIds = [];
      bulkOptTotalSavings = 0;
      bulkOptTotalProcessed = 0;

      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear;"></span> Optimizing Media...');
      $('#mmn-bulk-opt-progress-container').show();
      $('#mmn-bulk-opt-bar').css('width', '5%');
      $('#mmn-bulk-opt-status').text('Starting batch image optimization...');
      $('#mmn-bulk-opt-log').html('<div>[Init] Analyzing media library images...</div>');

      // Fetch stats first
      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_get_image_stats',
        nonce: mmnBapData.nonce,
      }).done(function (res) {
        var totalLegacy = (res.success && res.data) ? res.data.legacy : 0;
        if (totalLegacy <= 0) {
          $('#mmn-bulk-opt-bar').css('width', '100%');
          $('#mmn-bulk-opt-status').html('<span style="color:#16a34a; font-weight:600;">✓ All images are already WebP/AVIF optimized!</span>');
          $('#mmn-bulk-opt-log').append('<div style="color:#16a34a;">✓ No uncompressed JPEG/PNG images found in media library.</div>');
          $btn.prop('disabled', false).html('🚀 Convert &amp; Compress All Images Now');
          isBulkImageOptRunning = false;
          return;
        }

        $('#mmn-bulk-opt-log').append('<div>Found ' + totalLegacy + ' images to optimize. Starting chunk processing...</div>');
        runBulkImageOptimizationBatch(totalLegacy);
      }).fail(function () {
        runBulkImageOptimizationBatch(50); // fallback target
      });
    });

    function runBulkImageOptimizationBatch(estimatedTotal) {
      var deleteOrig = $('input[name="delete_orig_jpegs"]').is(':checked') ? 1 : 0;

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_bulk_convert_images',
        nonce: mmnBapData.nonce,
        batch_size: 6,
        delete_orig: deleteOrig,
        exclude_ids: bulkOptProcessedIds,
      }).done(function (res) {
        if (!res.success || !res.data) {
          $('#mmn-bulk-opt-status').text('Optimization stopped.');
          $('#mmn-bulk-opt-log').append('<div style="color:#ef4444;">❌ Error: ' + (res.data || 'Failed') + '</div>');
          finishBulkImageOptimization();
          return;
        }

        var d = res.data;
        var converted = d.converted || [];
        var batchProcessed = d.processed || 0;

        if (converted.length) {
          converted.forEach(function (c) {
            bulkOptProcessedIds.push(c.id);
            if (!c.skipped) {
              bulkOptTotalSavings += (c.old_size_kb - c.new_size_kb);
              bulkOptTotalProcessed++;
              $('#mmn-bulk-opt-log').append('<div>✓ Attachment #' + c.id + ': ' + c.old_size_kb + ' KB &rarr; <strong style="color:#16a34a;">' + c.new_size_kb + ' KB WebP</strong> (saved ' + c.saved_percent + '%)</div>');
            } else {
              $('#mmn-bulk-opt-log').append('<div style="color:#94a3b8;">ℹ️ Attachment #' + c.id + ' skipped (' + (c.message || '') + ')</div>');
            }
          });
        }

        var remaining = d.total || 0;
        var totalCalculated = Math.max(estimatedTotal, bulkOptTotalProcessed + remaining);
        var pct = totalCalculated > 0 ? Math.min(100, Math.round((bulkOptTotalProcessed / totalCalculated) * 100)) : 100;

        $('#mmn-bulk-opt-bar').css('width', pct + '%');
        $('#mmn-bulk-opt-status').text(bulkOptTotalProcessed + ' images optimized (' + Math.round(bulkOptTotalSavings) + ' KB saved)...');

        var $log = $('#mmn-bulk-opt-log');
        $log.scrollTop($log[0].scrollHeight);

        if (d.has_more && batchProcessed > 0) {
          setTimeout(function () {
            runBulkImageOptimizationBatch(totalCalculated);
          }, 300);
        } else {
          $('#mmn-bulk-opt-bar').css('width', '100%');
          $('#mmn-bulk-opt-status').html('<span style="color:#16a34a; font-weight:700;">🎉 Optimization Complete! Saved ' + Math.round(bulkOptTotalSavings) + ' KB.</span>');
          $('#mmn-bulk-opt-log').append('<div style="color:#16a34a; font-weight:bold; margin-top:6px;">🎉 Finished! All media library images successfully converted to WebP/AVIF.</div>');
          finishBulkImageOptimization(true);
        }
      }).fail(function () {
        $('#mmn-bulk-opt-log').append('<div style="color:#ef4444;">❌ Server connection timed out during batch.</div>');
        finishBulkImageOptimization();
      });
    }

    function finishBulkImageOptimization(isSuccess) {
      isBulkImageOptRunning = false;
      $('#mmn-btn-bulk-optimize-images').prop('disabled', false).html('🚀 Convert &amp; Compress All Images Now');
      if (isSuccess) {
        showAlert('Media library images optimized to WebP successfully! Total bandwidth saved: ' + Math.round(bulkOptTotalSavings) + ' KB.', 'success');
      }
    }

    // -------------------------------------------------------------------------
    // 1-By-1 Sync Google Doc Content
    // -------------------------------------------------------------------------
    $(document).on('click', '.mmn-btn-sync-doc', function (e) {
      e.preventDefault();
      var $btn = $(this);
      var id = $btn.data('id');
      var origHtml = $btn.html();

      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear; vertical-align:middle;"></span> Syncing...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_sync_single_doc',
        nonce: mmnBapData.nonce,
        id: id,
      }).done(function (res) {
        if (res.success && res.data) {
          $btn.html('<span class="dashicons dashicons-yes-alt" style="vertical-align:middle; color:#16a34a;"></span> Synced!');
          showAlert(res.data.message || 'Article successfully re-synced with latest Google Doc content!', 'success');
          if (res.data.title) {
            var $row = $btn.closest('tr');
            $row.find('.mmn-article-title-link, strong > span, .row-title').first().text(res.data.title);
          }
          setTimeout(function () {
            $btn.prop('disabled', false).html(origHtml);
          }, 3000);
        } else {
          $btn.prop('disabled', false).html(origHtml);
          showAlert(res.data || 'Failed to sync content from Google Doc.', 'error');
        }
      }).fail(function () {
        $btn.prop('disabled', false).html(origHtml);
        showAlert('Network or server error while syncing Google Doc.', 'error');
      });
    });

    // -------------------------------------------------------------------------
    // Bulk Sync Latest Docs Modal & Batch Engine
    // -------------------------------------------------------------------------
    var isBulkDocSyncRunning = false;
    var isBulkDocSyncCancelled = false;
    var bulkDocSyncOffset = 0;
    var bulkDocSyncTotal = 0;
    var bulkDocSyncScope = 'published';
    var bulkDocSyncIds = [];

    function openBulkSyncDocsModal(onlySelected) {
      var selectedIds = [];
      $('input[name="item_ids[]"]:checked').each(function () {
        selectedIds.push($(this).val());
      });
      $('.mmn-sync-selected-count').text(selectedIds.length);

      if (onlySelected && selectedIds.length > 0) {
        $('input[name="mmn_sync_scope"][value="selected"]').prop('checked', true);
      } else if (!onlySelected) {
        $('input[name="mmn_sync_scope"][value="published"]').prop('checked', true);
      }

      $('#mmn-sync-docs-config-form').show();
      $('#mmn-sync-docs-running-panel').hide();
      $('#mmn-sync-docs-complete-banner').hide();
      $('#mmn-btn-start-sync-docs').show().prop('disabled', false).html('🚀 Start Syncing Latest Docs');
      $('#mmn-btn-sync-docs-stop').hide();
      $('#mmn-btn-cancel-sync-docs').text('Close').prop('disabled', false);

      $('#mmn-bap-modal-sync-docs').fadeIn(150);
    }

    function closeBulkSyncDocsModal() {
      if (isBulkDocSyncRunning) {
        if (!confirm('Synchronization is currently running. Are you sure you want to exit?')) {
          return;
        }
        isBulkDocSyncCancelled = true;
      }
      $('#mmn-bap-modal-sync-docs').fadeOut(150);
    }

    $('#mmn-btn-open-bulk-sync-docs').on('click', function (e) {
      e.preventDefault();
      openBulkSyncDocsModal(false);
    });

    $('#mmn-btn-close-sync-docs-modal, #mmn-btn-cancel-sync-docs').on('click', function (e) {
      e.preventDefault();
      if ($(this).text().indexOf('Reload') !== -1) {
        location.reload();
        return;
      }
      closeBulkSyncDocsModal();
    });

    $('#mmn-btn-sync-docs-stop').on('click', function (e) {
      e.preventDefault();
      isBulkDocSyncCancelled = true;
      $(this).prop('disabled', true).text('Stopping...');
      $('#mmn-sync-docs-log').append('<div style="color:#f59e0b; margin-top:4px;">⚠️ Stop requested by user. Finishing current chunk...</div>');
    });

    $('#mmn-btn-start-sync-docs').on('click', function (e) {
      e.preventDefault();
      bulkDocSyncScope = $('input[name="mmn_sync_scope"]:checked').val() || 'published';
      bulkDocSyncIds = [];

      if (bulkDocSyncScope === 'selected') {
        $('input[name="item_ids[]"]:checked').each(function () {
          bulkDocSyncIds.push($(this).val());
        });
        if (!bulkDocSyncIds.length) {
          alert('Please select at least one article checkbox in the table first.');
          return;
        }
      }

      var createBackup = $('#mmn-sync-create-backup').is(':checked') ? 1 : 0;

      isBulkDocSyncRunning = true;
      isBulkDocSyncCancelled = false;
      bulkDocSyncOffset = 0;

      $('#mmn-sync-docs-config-form').slideUp(150);
      $('#mmn-sync-docs-running-panel').slideDown(150);
      $('#mmn-sync-docs-complete-banner').hide();
      $('#mmn-btn-start-sync-docs').hide();
      $('#mmn-btn-sync-docs-stop').show().prop('disabled', false).text('⏹️ Stop Sync');
      $('#mmn-btn-cancel-sync-docs').prop('disabled', true);

      $('#mmn-sync-docs-log').html('<div>[' + new Date().toLocaleTimeString() + '] Initializing synchronization engine...</div>');
      if (createBackup) {
        $('#mmn-sync-docs-log').append('<div>[' + new Date().toLocaleTimeString() + '] 💾 Creating automatic safety snapshot...</div>');
      }

      runBulkDocSyncBatch(0, bulkDocSyncScope, bulkDocSyncIds, createBackup);
    });

    function runBulkDocSyncBatch(offset, scope, ids, createBackup) {
      if (isBulkDocSyncCancelled) {
        finishBulkDocSync(false, 'Sync stopped by user.');
        return;
      }

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_bulk_sync_docs',
        nonce: mmnBapData.nonce,
        scope: scope,
        ids: ids,
        offset: offset,
        batch_size: 3,
        create_backup: (offset === 0 ? createBackup : 0),
      }).done(function (res) {
        if (!res.success || !res.data) {
          var err = res.data || 'Unknown error occurred.';
          $('#mmn-sync-docs-log').append('<div style="color:#ef4444;">❌ Batch Error: ' + err + '</div>');
          finishBulkDocSync(false, err);
          return;
        }

        var d = res.data;
        bulkDocSyncTotal = d.total || 0;
        var currentOffset = d.offset || 0;
        var items = d.items || [];

        items.forEach(function (it) {
          if (it.success) {
            $('#mmn-sync-docs-log').append('<div>✓ ID #' + it.id + ': <strong style="color:#5eead4;">' + escapeHtml(it.title) + '</strong> synced' + (it.wp_id ? ' &rarr; Post #' + it.wp_id : '') + '</div>');
          } else {
            $('#mmn-sync-docs-log').append('<div style="color:#f87171;">⚠️ ID #' + it.id + ' skipped: ' + escapeHtml(it.error || 'Failed') + '</div>');
          }
        });

        var pct = bulkDocSyncTotal > 0 ? Math.min(100, Math.round((currentOffset / bulkDocSyncTotal) * 100)) : 100;
        $('#mmn-sync-docs-progressbar').css('width', pct + '%');
        $('#mmn-sync-docs-count-badge').text(currentOffset + ' / ' + bulkDocSyncTotal);
        $('#mmn-sync-docs-status-title').text('Syncing articles (' + currentOffset + ' of ' + bulkDocSyncTotal + ')...');

        var $log = $('#mmn-sync-docs-log');
        $log.scrollTop($log[0].scrollHeight);

        if (d.has_more && !isBulkDocSyncCancelled) {
          setTimeout(function () {
            runBulkDocSyncBatch(currentOffset, scope, ids, 0);
          }, 350);
        } else {
          $('#mmn-sync-docs-progressbar').css('width', '100%');
          $('#mmn-sync-docs-status-title').html('<span style="color:#0f766e; font-weight:700;">🎉 Synchronization Finished!</span>');
          $('#mmn-sync-docs-complete-banner').slideDown(150);
          finishBulkDocSync(true, 'All articles updated successfully!');
        }
      }).fail(function () {
        $('#mmn-sync-docs-log').append('<div style="color:#ef4444;">❌ Server request timed out or returned an error.</div>');
        finishBulkDocSync(false, 'Request timeout.');
      });
    }

    function finishBulkDocSync(isSuccess, message) {
      isBulkDocSyncRunning = false;
      $('#mmn-btn-sync-docs-stop').hide();
      $('#mmn-btn-cancel-sync-docs').prop('disabled', false).text('Done (Reload Table)');
      if (isSuccess) {
        showAlert(message, 'success');
      }
    }

    // -------------------------------------------------------------------------
    // Backup & Restore Engine Hub
    // -------------------------------------------------------------------------
    function openBackupModal() {
      $('#mmn-bap-modal-backup').fadeIn(150);
      loadBackupSnapshots();
    }

    function closeBackupModal() {
      $('#mmn-bap-modal-backup').fadeOut(150);
    }

    $('#mmn-btn-open-backup-modal').on('click', function (e) {
      e.preventDefault();
      openBackupModal();
    });

    $('#mmn-btn-close-backup-modal, #mmn-btn-dismiss-backup-modal').on('click', function (e) {
      e.preventDefault();
      closeBackupModal();
    });

    // Auto-load on settings page if backup table is present
    if ($('#mmn-settings-backup-tbody').length) {
      loadBackupSnapshots();
    }

    function loadBackupSnapshots() {
      var loadingHtml = '<tr><td colspan="5" style="text-align:center; padding:18px; color:#64748b;"><span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear; vertical-align:middle;"></span> Loading backup snapshots...</td></tr>';
      $('#mmn-backup-list-tbody').html(loadingHtml);
      $('#mmn-settings-backup-tbody').html(loadingHtml);

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_list_backups',
        nonce: mmnBapData.nonce,
      }).done(function (res) {
        if (res.success && res.data && res.data.backups) {
          renderBackupTable(res.data.backups);
        } else {
          var errHtml = '<tr><td colspan="5" style="text-align:center; padding:16px; color:#ef4444;">Failed to load backups.</td></tr>';
          $('#mmn-backup-list-tbody').html(errHtml);
          $('#mmn-settings-backup-tbody').html(errHtml);
        }
      }).fail(function () {
        var errHtml = '<tr><td colspan="5" style="text-align:center; padding:16px; color:#ef4444;">Error connecting to server.</td></tr>';
        $('#mmn-backup-list-tbody').html(errHtml);
        $('#mmn-settings-backup-tbody').html(errHtml);
      });
    }

    function renderBackupTable(backups) {
      if (!backups || !backups.length) {
        var emptyHtml = '<tr><td colspan="5" style="text-align:center; padding:24px; color:#64748b;">No backup snapshots found yet. Click <strong>Create Backup Now</strong> above to create your first snapshot.</td></tr>';
        $('#mmn-backup-list-tbody').html(emptyHtml);
        $('#mmn-settings-backup-tbody').html(emptyHtml);
        return;
      }

      var rows = '';
      backups.forEach(function (b) {
        var isAuto = (b.reason || '').toLowerCase().indexOf('auto') !== -1;
        var badge = isAuto 
          ? '<span style="background:#e0f2fe; color:#0369a1; font-size:10.5px; padding:2px 6px; border-radius:4px; font-weight:600; margin-right:6px;">AUTO</span>' 
          : '<span style="background:#f1f5f9; color:#475569; font-size:10.5px; padding:2px 6px; border-radius:4px; font-weight:600; margin-right:6px;">MANUAL</span>';
        
        var downloadUrl = mmnBapData.ajax_url + '?action=mmn_bap_download_backup&file=' + encodeURIComponent(b.filename) + '&_wpnonce=' + (mmnBapData.download_backup_nonce || '');

        rows += '<tr>';
        rows += '<td style="font-size:12px; font-weight:600; color:#1e293b; white-space:nowrap;">' + escapeHtml(b.created_at_formatted || b.created_at) + '</td>';
        rows += '<td style="font-size:12.5px;">' + badge + '<span title="' + escapeHtml(b.filename) + '">' + escapeHtml(b.reason || 'Snapshot') + '</span></td>';
        rows += '<td style="text-align:center; font-size:12px; font-weight:600; color:#0f766e;">' + (b.total_items || 0) + '</td>';
        rows += '<td style="text-align:center; font-size:12px; color:#64748b;">' + (b.size_kb || 0) + ' KB</td>';
        rows += '<td style="text-align:right; white-space:nowrap;">';
        rows += '  <a href="' + downloadUrl + '" class="button button-small" title="Download backup JSON"><span class="dashicons dashicons-download" style="vertical-align:middle; margin-top:-2px;"></span> Download</a> ';
        rows += '  <button type="button" class="button button-small mmn-btn-restore-backup" data-file="' + escapeHtml(b.filename) + '" style="color:#0284c7; font-weight:600;" title="Restore this snapshot"><span class="dashicons dashicons-undo" style="vertical-align:middle; margin-top:-2px;"></span> Restore</button> ';
        rows += '  <button type="button" class="button button-small mmn-btn-delete-backup" data-file="' + escapeHtml(b.filename) + '" style="color:#dc2626;" title="Delete snapshot"><span class="dashicons dashicons-trash" style="vertical-align:middle; margin-top:-2px;"></span></button>';
        rows += '</td>';
        rows += '</tr>';
      });

      $('#mmn-backup-list-tbody').html(rows);
      $('#mmn-settings-backup-tbody').html(rows);
    }

    // 1-Click Snapshot Creation
    $(document).on('click', '#mmn-btn-create-snapshot-now, #mmn-btn-settings-create-backup', function (e) {
      e.preventDefault();
      var $btn = $(this);
      var defaultNote = 'Manual snapshot (' + new Date().toLocaleDateString() + ' ' + new Date().toLocaleTimeString() + ')';
      var reason = prompt('Enter a short note or description for this backup snapshot:', defaultNote);
      if (reason === null) return;
      if (!reason.trim()) reason = defaultNote;

      var origHtml = $btn.html();
      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear; vertical-align:middle;"></span> Creating Snapshot...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_create_backup',
        nonce: mmnBapData.nonce,
        reason: reason,
      }).done(function (res) {
        $btn.prop('disabled', false).html(origHtml);
        if (res.success && res.data) {
          showAlert(res.data.message || 'Backup snapshot created successfully!', 'success');
          if (res.data.backups) {
            renderBackupTable(res.data.backups);
          } else {
            loadBackupSnapshots();
          }
        } else {
          showAlert(res.data || 'Failed to create backup snapshot.', 'error');
        }
      }).fail(function () {
        $btn.prop('disabled', false).html(origHtml);
        showAlert('Server error while creating backup snapshot.', 'error');
      });
    });

    // 1-Click Restore Snapshot
    $(document).on('click', '.mmn-btn-restore-backup', function (e) {
      e.preventDefault();
      var $btn = $(this);
      var filename = $btn.data('file');
      if (!filename) return;

      var confirmMsg = '⚠️ RESTORE SAFETY CONFIRMATION:\n\n' +
        'Are you sure you want to restore from snapshot "' + filename + '"?\n\n' +
        '• Your article queue records, titles, and live post contents will be restored.\n' +
        '• An automatic safety backup of your CURRENT state will be taken before restoring.\n\n' +
        'Click OK to proceed with restore.';

      if (!confirm(confirmMsg)) return;

      var origHtml = $btn.html();
      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear; vertical-align:middle;"></span> Restoring...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_restore_backup',
        nonce: mmnBapData.nonce,
        filename: filename,
      }).done(function (res) {
        $btn.prop('disabled', false).html(origHtml);
        if (res.success && res.data) {
          alert('🎉 Restore Complete!\n\n' + (res.data.message || 'Snapshot restored successfully.') + '\n\nThe page will now reload.');
          location.reload();
        } else {
          alert('❌ Restore failed: ' + (res.data || 'Unknown error.'));
        }
      }).fail(function () {
        $btn.prop('disabled', false).html(origHtml);
        alert('❌ Server error while restoring backup.');
      });
    });

    // Delete Snapshot
    $(document).on('click', '.mmn-btn-delete-backup', function (e) {
      e.preventDefault();
      var $btn = $(this);
      var filename = $btn.data('file');
      if (!filename) return;

      if (!confirm('Are you sure you want to permanently delete backup snapshot "' + filename + '"?')) {
        return;
      }

      $btn.prop('disabled', true);
      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_delete_backup',
        nonce: mmnBapData.nonce,
        filename: filename,
      }).done(function (res) {
        if (res.success && res.data) {
          showAlert(res.data.message || 'Backup deleted successfully.', 'success');
          if (res.data.backups) {
            renderBackupTable(res.data.backups);
          } else {
            loadBackupSnapshots();
          }
        } else {
          showAlert(res.data || 'Failed to delete backup.', 'error');
          $btn.prop('disabled', false);
        }
      }).fail(function () {
        showAlert('Server error while deleting backup.', 'error');
        $btn.prop('disabled', false);
      });
    });

    // Upload & Restore Backup JSON
    $(document).on('click', '#mmn-btn-trigger-upload-backup, #mmn-btn-settings-upload-backup', function (e) {
      e.preventDefault();
      $('#mmn-backup-file-input').val('').trigger('click');
    });

    $('#mmn-backup-file-input').on('change', function () {
      var files = this.files;
      if (!files || !files.length) return;
      var file = files[0];

      if (!file.name.endsWith('.json')) {
        alert('Please select a valid backup .json file.');
        return;
      }

      var confirmMsg = '📤 RESTORE FROM UPLOADED FILE:\n\n' +
        'File: ' + file.name + ' (' + Math.round(file.size / 1024) + ' KB)\n\n' +
        'Are you sure you want to restore the entire article database from this file?\n' +
        'An automatic safety snapshot of your current state will be created first.\n\n' +
        'Click OK to upload and restore.';

      if (!confirm(confirmMsg)) {
        $(this).val('');
        return;
      }

      var formData = new FormData();
      formData.append('action', 'mmn_bap_upload_backup');
      formData.append('nonce', mmnBapData.nonce);
      formData.append('backup_file', file);

      var $uploadBtns = $('#mmn-btn-trigger-upload-backup, #mmn-btn-settings-upload-backup');
      $uploadBtns.prop('disabled', true).text('Restoring from file...');

      $.ajax({
        url: mmnBapData.ajax_url,
        type: 'POST',
        data: formData,
        contentType: false,
        processData: false,
        success: function (res) {
          $uploadBtns.prop('disabled', false).html('<span class="dashicons dashicons-upload" style="vertical-align:middle; margin-top:-2px;"></span> 📤 Restore from File');
          if (res.success && res.data) {
            alert('🎉 Backup File Restored Successfully!\n\n' + (res.data.message || 'Restored from uploaded file.') + '\n\nThe page will now reload.');
            location.reload();
          } else {
            alert('❌ Restore from file failed: ' + (res.data || 'Unknown error.'));
          }
        },
        error: function () {
          $uploadBtns.prop('disabled', false).html('<span class="dashicons dashicons-upload" style="vertical-align:middle; margin-top:-2px;"></span> 📤 Restore from File');
          alert('❌ Server error while uploading backup file.');
        }
      });
    });

    // -------------------------------------------------------------------------
    // 🔗 1-Click Blog Post URL Converter & 301 Redirect Engine
    // -------------------------------------------------------------------------
    function slugify(text) {
      return text.toString().toLowerCase()
        .replace(/\s+/g, '-')           // Replace spaces with -
        .replace(/[^\w\-]+/g, '')       // Remove all non-word chars
        .replace(/\-\-+/g, '-')         // Replace multiple - with single -
        .replace(/^-+/, '')             // Trim - from start of text
        .replace(/-+$/, '');            // Trim - from end of text
    }

    // Open URL Converter Modal from Header
    $('#mmn-btn-open-url-converter').on('click', function () {
      $('#mmn-url-conv-result').hide();
      $('#mmn-bap-modal-url-converter').fadeIn(200);
    });

    // Open URL Converter Modal from Table Row Button
    $(document).on('click', '.mmn-btn-row-url-conv', function () {
      var $btn = $(this);
      var postId = $btn.data('post-id');
      var keyword = $btn.data('keyword') || '';
      var slug = $btn.data('slug') || '';
      var url = $btn.data('url') || '';

      $('#mmn-url-conv-result').hide();
      $('#mmn-url-conv-select-post').val(postId);
      $('#mmn-url-conv-keyword-input').val(keyword);

      if (url) {
        $('#mmn-url-conv-current-url').text(url);
        $('#mmn-url-conv-current-card').show();
      }

      var cleanSlug = slug || slugify(keyword);
      $('#mmn-url-conv-preview-slug').text(cleanSlug || 'your-keyword-slug');

      $('#mmn-bap-modal-url-converter').fadeIn(200);
    });

    // Select Post Change Handler
    $('#mmn-url-conv-select-post').on('change', function () {
      var $opt = $(this).find('option:selected');
      var url = $opt.data('url') || '';
      var keyword = $opt.data('keyword') || '';
      var slug = $opt.data('slug') || '';

      if (url) {
        $('#mmn-url-conv-current-url').text(url);
        $('#mmn-url-conv-current-card').slideDown(150);
      } else {
        $('#mmn-url-conv-current-card').slideUp(150);
      }

      $('#mmn-url-conv-keyword-input').val(keyword);
      var cleanSlug = slug || slugify(keyword);
      $('#mmn-url-conv-preview-slug').text(cleanSlug || 'your-keyword-slug');
      $('#mmn-url-conv-result').hide();
    });

    // Keyword Input Realtime Preview
    $('#mmn-url-conv-keyword-input').on('input', function () {
      var raw = $(this).val();
      var cleanSlug = slugify(raw);
      $('#mmn-url-conv-preview-slug').text(cleanSlug || 'your-keyword-slug');
    });

    // Clean Slug Button
    $('#mmn-url-conv-btn-clean').on('click', function () {
      var raw = $('#mmn-url-conv-keyword-input').val();
      var cleanSlug = slugify(raw);
      $('#mmn-url-conv-keyword-input').val(cleanSlug);
      $('#mmn-url-conv-preview-slug').text(cleanSlug || 'your-keyword-slug');
    });

    // Close URL Converter Modal
    $('#mmn-bap-modal-url-converter .mmn-bap-modal-close, #mmn-bap-modal-url-converter .mmn-bap-modal-backdrop').on('click', function () {
      $('#mmn-bap-modal-url-converter').fadeOut(200);
    });

    // Submit URL Conversion
    $('#mmn-url-conv-submit-btn').on('click', function () {
      var postId = $('#mmn-url-conv-select-post').val();
      var keyword = $('#mmn-url-conv-keyword-input').val().trim();
      var slug = slugify(keyword);

      if (!postId) {
        alert('Please select a blog post first.');
        $('#mmn-url-conv-select-post').focus();
        return;
      }

      if (!slug) {
        alert('Please enter a target keyword or slug.');
        $('#mmn-url-conv-keyword-input').focus();
        return;
      }

      var $btn = $(this);
      $btn.prop('disabled', true).text('Updating URL & Redirects...');
      var $res = $('#mmn-url-conv-result');
      $res.hide();

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_convert_post_url',
        nonce: mmnBapData.nonce,
        post_id: postId,
        new_slug: slug,
        new_keyword: keyword
      })
      .done(function (resp) {
        $btn.prop('disabled', false).text('🚀 Update URL in 1 Click');
        if (resp.success && resp.data) {
          var d = resp.data;
          $res.css({
            background: '#f0fdf4',
            border: '1px solid #bbf7d0',
            color: '#166534',
            display: 'block'
          }).html(
            '<strong>🎉 URL Updated Successfully!</strong><br>' +
            '<span style="font-size:12.5px;">New URL: <a href="' + d.new_url + '" target="_blank" style="color:#0284c7; font-weight:700;">' + d.new_url + '</a></span><br>' +
            '<span style="font-size:11.5px; color:#15803d;">Old URL is now automatically 301 redirected to the new URL.</span>'
          );

          // Update current url card
          $('#mmn-url-conv-current-url').text(d.new_url);

          // Update option in dropdown
          var $opt = $('#mmn-url-conv-select-post').find('option[value="' + postId + '"]');
          $opt.data('slug', d.new_slug);
          $opt.data('url', d.new_url);
        } else {
          $res.css({
            background: '#fef2f2',
            border: '1px solid #fecaca',
            color: '#991b1b',
            display: 'block'
          }).html('<strong>❌ Error:</strong> ' + (resp.data ? resp.data.message : 'Failed to update URL.'));
        }
      })
      .fail(function () {
        $btn.prop('disabled', false).text('🚀 Update URL in 1 Click');
        $res.css({
          background: '#fef2f2',
          border: '1px solid #fecaca',
          color: '#991b1b',
          display: 'block'
        }).html('<strong>❌ Server Error:</strong> Request failed. Please check network or permissions.');
      });
    });

    // -------------------------------------------------------------------------
    // ✨ Auto-Fix All Blog Post Summaries
    // -------------------------------------------------------------------------
    $('#mmn-btn-fix-all-summaries').on('click', function () {
      var confirmMsg = '✨ AUTO-FIX ALL BLOG SUMMARIES:\n\n' +
        'This will re-scan all published articles on your website, extract clean, substantive opening summaries directly from the real post content, and fix all messy or generic card previews on /blogs/.\n\n' +
        'Would you like to run this now?';

      if (!confirm(confirmMsg)) {
        return;
      }

      var $btn = $(this);
      var originalHtml = $btn.html();
      $btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: rotation 1.5s infinite linear; vertical-align:middle;"></span> Fixing Summaries...');

      $.post(mmnBapData.ajax_url, {
        action: 'mmn_bap_fix_all_summaries',
        nonce: mmnBapData.nonce
      })
      .done(function (resp) {
        $btn.prop('disabled', false).html(originalHtml);
        if (resp.success && resp.data) {
          alert('🎉 ' + resp.data.message + '\n\nUpdated ' + (resp.data.updated_count || 0) + ' articles. The page will now reload.');
          location.reload();
        } else {
          alert('❌ ' + (resp.data ? resp.data.message : 'Failed to fix summaries.'));
        }
      })
      .fail(function () {
        $btn.prop('disabled', false).html(originalHtml);
        alert('❌ Server error while updating summaries.');
      });
    });

  });
})(jQuery);
