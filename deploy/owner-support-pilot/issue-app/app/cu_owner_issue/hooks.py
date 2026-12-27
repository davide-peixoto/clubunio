app_name = "cu_owner_issue"
app_title = "ClubUnio Owner Issue"
app_publisher = "ClubUnio"
app_description = "Verify ClubUnio support customer links"
app_email = "support@example.invalid"
app_license = "Proprietary"
doc_events = {
    "Issue": {
        "before_validate": "cu_owner_issue.binding.preserve",
        "before_save": "cu_owner_issue.binding.preserve",
    }
}
