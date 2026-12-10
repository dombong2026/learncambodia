<?php

return json_decode(<<<'JSON'
{
  "admin": [
    {
      "key": "dashboard",
      "title": "Dashboard",
      "icon": "layout",
      "items": [
        {
          "key": "overview",
          "label": "Overview",
          "route": "admin.overview"
        },
        {
          "key": "profile",
          "label": "Profile",
          "route": "admin.profile.edit"
        }
      ]
    },
    {
      "key": "advertisement",
      "title": "Advertisement",
      "icon": "megaphone",
      "items": [
        {
          "key": "internal-ads",
          "label": "Internal Ads"
        },
        {
          "key": "google-ads",
          "label": "Google Ads"
        },
        {
          "key": "facebook-ads",
          "label": "Facebook Ads"
        },
        {
          "key": "third-party-ads",
          "label": "Third Party Ads"
        }
      ]
    },
    {
      "key": "content",
      "title": "Content",
      "icon": "files",
      "items": [
        {
          "key": "home",
          "label": "Home",
          "route": "admin.appearance.edit",
          "parameters": {
            "section": "home"
          }
        },
        {
          "key": "about",
          "label": "About",
          "route": "admin.appearance.edit",
          "parameters": {
            "section": "about"
          }
        },
        {
          "key": "contact",
          "label": "Contact",
          "route": "admin.appearance.edit",
          "parameters": {
            "section": "contact"
          }
        },
        {
          "key": "media-library",
          "label": "Media Library",
          "route": "admin.media-library.index"
        }
      ]
    },
    {
      "key": "appearance",
      "title": "Appearance",
      "icon": "palette",
      "items": [
        {
          "key": "all",
          "label": "Appearance Overview",
          "route": "admin.appearance.index"
        },
        {
          "key": "header",
          "label": "Header",
          "route": "admin.appearance.edit",
          "parameters": {
            "section": "header"
          }
        },
        {
          "key": "menu",
          "label": "Menu",
          "route": "admin.appearance.edit",
          "parameters": {
            "section": "menu"
          }
        },
        {
          "key": "footer",
          "label": "Footer",
          "route": "admin.appearance.edit",
          "parameters": {
            "section": "footer"
          }
        },
        {
          "key": "typography",
          "label": "Typography",
          "route": "admin.appearance.edit",
          "parameters": {
            "section": "typography"
          }
        },
        {
          "key": "auth",
          "label": "Authentication",
          "route": "admin.appearance.edit",
          "parameters": {
            "section": "auth"
          }
        }
      ]
    },
    {
      "key": "language-test",
      "title": "Language Test & Qualifications",
      "icon": "graduation",
      "items": [
        {
          "key": "a1",
          "label": "CEFR A1"
        },
        {
          "key": "a2",
          "label": "CEFR A2"
        },
        {
          "key": "b1",
          "label": "CEFR B1"
        },
        {
          "key": "b2",
          "label": "CEFR B2"
        },
        {
          "key": "c1",
          "label": "CEFR C1"
        },
        {
          "key": "c2",
          "label": "CEFR C2"
        },
        {
          "key": "tesol",
          "label": "TESOL"
        },
        {
          "key": "celta",
          "label": "CELTA"
        },
        {
          "key": "delta",
          "label": "DELTA"
        },
        {
          "key": "tkt",
          "label": "TKT"
        },
        {
          "key": "teyl",
          "label": "TEYL"
        },
        {
          "key": "esl",
          "label": "ESL"
        },
        {
          "key": "efl",
          "label": "EFL"
        },
        {
          "key": "pte",
          "label": "PTE"
        },
        {
          "key": "det",
          "label": "DET"
        },
        {
          "key": "oet",
          "label": "OET"
        },
        {
          "key": "celpip",
          "label": "CELPIP"
        },
        {
          "key": "fce",
          "label": "FCE"
        },
        {
          "key": "cae",
          "label": "CAE"
        },
        {
          "key": "cpe",
          "label": "CPE"
        },
        {
          "key": "cefr",
          "label": "CEFR"
        },
        {
          "key": "tefl",
          "label": "TEFL"
        },
        {
          "key": "toeic",
          "label": "TOEIC"
        },
        {
          "key": "toefl",
          "label": "TOEFL"
        },
        {
          "key": "ielts",
          "label": "IELTS"
        }
      ]
    },
    {
      "key": "page-manager",
      "title": "Page Manager",
      "icon": "file",
      "items": [
        {
          "key": "all",
          "label": "All",
          "route": "admin.editorial.index",
          "parameters": {
            "kind": "pages"
          }
        },
        {
          "key": "create",
          "label": "Create",
          "route": "admin.editorial.create",
          "parameters": {
            "kind": "pages"
          }
        }
      ]
    },
    {
      "key": "post-manager",
      "title": "Post Manager",
      "icon": "pen",
      "items": [
        {
          "key": "all",
          "label": "All",
          "route": "admin.editorial.index",
          "parameters": {
            "kind": "posts"
          }
        },
        {
          "key": "create",
          "label": "Create",
          "route": "admin.editorial.create",
          "parameters": {
            "kind": "posts"
          }
        },
        {
          "key": "category",
          "label": "Category",
          "route": "admin.post-terms.index",
          "parameters": {
            "kind": "categories"
          }
        },
        {
          "key": "tag",
          "label": "Tag",
          "route": "admin.post-terms.index",
          "parameters": {
            "kind": "tags"
          }
        }
      ]
    },
    {
      "key": "support-center",
      "title": "Support Center",
      "icon": "headphones",
      "items": [
        {
          "key": "contact",
          "label": "Contact",
          "route": "admin.contact-inquiries.index"
        },
        {
          "key": "faqs",
          "label": "FAQs",
          "route": "admin.editorial.index",
          "parameters": {
            "kind": "faqs"
          }
        },
        {
          "key": "help-articles",
          "label": "Help Articles",
          "route": "admin.editorial.index",
          "parameters": {
            "kind": "help-articles"
          }
        },
        {
          "key": "live-chat",
          "label": "Live Chat",
          "route": "admin.support.index",
          "parameters": {
            "kind": "chats"
          }
        },
        {
          "key": "ticketing",
          "label": "Ticket",
          "route": "admin.support.index",
          "parameters": {
            "kind": "tickets"
          }
        }
      ]
    },
    {
      "key": "policy-center",
      "title": "Policy Center",
      "icon": "shield",
      "items": [
        {
          "key": "all",
          "label": "All",
          "route": "admin.editorial.index",
          "parameters": {
            "kind": "policies"
          }
        },
        {
          "key": "create",
          "label": "Create",
          "route": "admin.editorial.create",
          "parameters": {
            "kind": "policies"
          }
        }
      ]
    },
    {
      "key": "user-manager",
      "title": "User Manager",
      "icon": "users",
      "items": [
        {
          "key": "all",
          "label": "All Users",
          "route": "admin.users.index"
        },
        {
          "key": "create",
          "label": "Create"
        },
        {
          "key": "settings",
          "label": "Settings"
        }
      ]
    },
    {
      "key": "finance-manager",
      "title": "Finance Manager",
      "icon": "wallet",
      "items": [
        {
          "key": "payment-method",
          "label": "Payment Methods"
        }
      ]
    },
    {
      "key": "system-settings",
      "title": "System Settings",
      "icon": "settings",
      "items": [
        {"key": "basic", "label": "Basic"},
        {"key": "branding", "label": "Branding", "route": "admin.system-settings.branding"},
        {"key": "security", "label": "Security", "route": "admin.system-settings.security"},
        {"key": "social-auth", "label": "Social Auth", "route": "admin.system-settings.social-auth"},
        {"key": "smtp", "label": "SMTP", "route": "admin.system-settings.smtp"},
        {"key": "email-templates", "label": "Email Templates", "route": "admin.system-settings.email-templates"},
        {"key": "cloud-storage", "label": "Cloud Storage", "route": "admin.system-settings.cloud-storage"},
        {"key": "mcp", "label": "MCP Management", "route": "admin.system-settings.mcp"},
        {"key": "openai", "label": "OpenAI API", "route": "admin.system-settings.openai.edit"},
        {"key": "player", "label": "Player Settings", "route": "admin.system-settings.player.edit"}
      ]
    },
    {
      "key": "category",
      "title": "Category",
      "icon": "layers",
      "items": [
        {
          "key": "all",
          "label": "Course Categories",
          "route": "admin.categories.index"
        },
        {
          "key": "create",
          "label": "Create Course Category",
          "route": "admin.categories.create"
        },
        {
          "key": "cefr",
          "label": "CEFR Levels",
          "route": "admin.cefr.index"
        }
      ]
    },
    {
      "key": "courses",
      "title": "Courses",
      "icon": "book",
      "items": [
        {
          "key": "all",
          "label": "All Courses",
          "route": "admin.courses.index"
        },
        {
          "key": "create",
          "label": "Create Course",
          "route": "admin.course-builder.create"
        },
        {
          "key": "instructors",
          "label": "Instructors",
          "route": "admin.instructors.index"
        },
        {
          "key": "enrollments",
          "label": "Enrollments",
          "route": "admin.reviews.index",
          "parameters": {
            "focus": "enrollments"
          }
        },
        {
          "key": "quizzes",
          "label": "Practice Quizzes",
          "route": "admin.quizzes.index"
        },
        {
          "key": "homework",
          "label": "Homework Reviews",
          "route": "admin.homework.reviews"
        }
      ]
    },
    {
      "key": "course-appearance",
      "title": "Course Appearance",
      "items": [
        {"key": "course", "label": "Course Appearance", "route": "admin.appearance.edit", "parameters": {"section": "course"}},
        {"key": "catalog", "label": "Catalog Appearance", "route": "admin.appearance.edit", "parameters": {"section": "catalog"}}
      ]
    },
    {
      "key": "examination",
      "title": "Examination",
      "items": [
        {"key": "exams", "label": "Exams", "route": "admin.exams.index"},
        {"key": "create", "label": "Create Exam", "route": "admin.exams.create"},
        {"key": "exam-types", "label": "Exam Types", "route": "admin.exam-types.index"},
        {"key": "certificate-types", "label": "Certificate Types", "route": "admin.certificate-types.index"},
        {"key": "templates", "label": "Certificate Templates", "route": "admin.certificate-templates.index"},
        {"key": "certificates", "label": "Issued Certificates", "route": "admin.certificates.index"}
      ]
    },
    {
      "key": "quiz-manager",
      "title": "Quiz Manager",
      "items": [
        {"key": "quizzes", "label": "Quizzes", "route": "admin.quizzes-manager.index"},
        {"key": "create", "label": "Create Quiz", "route": "admin.quizzes-manager.create"},
        {"key": "quiz-types", "label": "Quiz Types", "route": "admin.quiz-types.index"}
      ]
    },
    {
      "key": "approvals",
      "title": "Review & Approvals",
      "icon": "shield",
      "items": [
        {
          "key": "course-reviews",
          "label": "Course Reviews",
          "route": "admin.reviews.index",
          "parameters": {
            "focus": "courses"
          }
        },
        {
          "key": "appearance-reviews",
          "label": "Appearance Reviews",
          "route": "admin.reviews.index",
          "parameters": {
            "focus": "appearance"
          }
        },
        {
          "key": "enrollment-reviews",
          "label": "Enrollment Reviews",
          "route": "admin.reviews.index",
          "parameters": {
            "focus": "enrollments"
          }
        }
      ]
    },
    {
      "key": "learning-insights",
      "title": "Learning Reports",
      "icon": "activity",
      "items": [
        {
          "key": "overview",
          "label": "Learning Analytics",
          "route": "admin.learning.report"
        }
      ]
    },
    {
      "key": "academic-quality",
      "title": "Academic Quality",
      "icon": "award",
      "items": [
        {
          "key": "gradebook",
          "label": "Assignment Gradebook",
          "route": "admin.academic.gradebook"
        },
        {
          "key": "evidence",
          "label": "Certificate Evidence Review",
          "route": "admin.academic.evidence"
        }
      ]
    }
  ],
  "student": [
    {
      "key": "dashboard",
      "title": "Dashboard",
      "icon": "layout",
      "items": [
        {
          "key": "overview",
          "label": "Overview",
          "route": "account.overview"
        },
        {
          "key": "profile",
          "label": "Profile",
          "route": "account.profile.edit"
        }
      ]
    },
    {
      "key": "learning",
      "title": "My Learning",
      "icon": "book",
      "items": [
        {
          "key": "categories",
          "label": "Course Catalog",
          "route": "account.categories"
        },
        {
          "key": "courses",
          "label": "My Enrollments",
          "route": "account.enrollments.index"
        },
        {
          "key": "progress",
          "label": "Learning Progress",
          "route": "account.progress.index"
        },
        {
          "key": "certificates",
          "label": "My Certificates",
          "route": "account.certificates.index"
        },
        {
          "key": "cefr",
          "label": "CEFR Guide",
          "route": "account.cefr"
        },
        {
          "key": "course-catalog",
          "label": "Available Courses",
          "route": "account.courses.index"
        },
        {
          "key": "saved-courses",
          "label": "Saved Courses",
          "route": "account.saved-courses.index"
        },
        {
          "key": "study-planner",
          "label": "Study Planner",
          "route": "account.planner.index"
        },
        {
          "key": "lesson-notes",
          "label": "Lesson Notes",
          "route": "account.notes.index"
        }
      ]
    },
    {
      "key": "homework",
      "title": "Course Assignments",
      "icon": "clipboard-list",
      "items": [
        {
          "key": "available",
          "label": "My Assignments",
          "route": "account.homework.index"
        },
        {
          "key": "submissions",
          "label": "Submitted Work",
          "route": "account.homework.submissions"
        }
      ]
    },
    {
      "key": "assessments",
      "title": "Assessments",
      "icon": "graduation",
      "items": [
        {"key": "standalone-exams", "label": "Standalone Exams", "route": "assessments.exams"},
        {"key": "standalone-quizzes", "label": "Quick Quizzes", "route": "assessments.quizzes"},
        {"key": "assigned", "label": "Assigned Assessments", "route": "account.assessments.index"},

        {
          "key": "placement",
          "label": "Placement Test"
        },
        {
          "key": "results",
          "label": "My Results"
        },
        {
          "key": "practice",
          "label": "Practice Quizzes",
          "route": "account.practice.index"
        },
        {
          "key": "practice-history",
          "label": "Practice Results",
          "route": "account.practice.history"
        }
      ]
    },
    {
      "key": "support",
      "title": "Student Support",
      "icon": "headphones",
      "items": [
        {
          "key": "help",
          "label": "Help Center",
          "route": "account.help"
        },
        {
          "key": "tickets",
          "label": "My Tickets"
        },
        {
          "key": "settings",
          "label": "Account Settings",
          "route": "account.profile.edit"
        }
      ]
    }
  ],
  "developer": [
    {
      "key": "dashboard",
      "title": "Dashboard",
      "icon": "layout",
      "items": [
        {
          "key": "overview",
          "label": "Overview",
          "route": "developer.overview"
        },
        {
          "key": "profile",
          "label": "Profile",
          "route": "developer.profile.edit"
        }
      ]
    },
    {
      "key": "api-center",
      "title": "API Center",
      "icon": "code",
      "items": [
        {
          "key": "endpoints",
          "label": "API Endpoints",
          "route": "developer.apis"
        },
        {
          "key": "docs",
          "label": "Documentation",
          "route": "developer.apis"
        },
        {
          "key": "catalog",
          "label": "Catalog API",
          "route": "developer.apis"
        }
      ]
    },
    {
      "key": "credentials",
      "title": "API Credentials",
      "icon": "key",
      "items": [
        {
          "key": "tokens",
          "label": "Access Tokens",
          "route": "developer.tokens.index"
        },
        {
          "key": "new",
          "label": "Create Token",
          "route": "developer.tokens.index"
        }
      ]
    },
    {
      "key": "operations",
      "title": "Operations",
      "icon": "activity",
      "items": [
        {
          "key": "usage",
          "label": "Usage & Limits",
          "route": "developer.usage"
        },
        {
          "key": "security",
          "label": "Security",
          "route": "developer.profile.edit"
        }
      ]
    }
  ],
  "instructor": [
    {
      "key": "dashboard",
      "title": "Dashboard",
      "icon": "layout",
      "items": [
        {
          "key": "overview",
          "label": "Overview",
          "route": "instructor.overview"
        },
        {
          "key": "profile",
          "label": "Profile & Security",
          "route": "instructor.profile.edit"
        }
      ]
    },
    {
      "key": "teaching",
      "title": "Teaching Courses",
      "icon": "book",
      "items": [
        {
          "key": "courses",
          "label": "My Assigned Courses",
          "route": "instructor.courses.index"
        },
        {
          "key": "assignments",
          "label": "Homework Builder",
          "route": "instructor.homework.index"
        },
        {
          "key": "insights",
          "label": "Teaching Insights",
          "route": "instructor.insights.index"
        }
      ]
    },
    {
      "key": "assessment",
      "title": "Assignment & Grading",
      "icon": "clipboard-list",
      "items": [
        {
          "key": "submissions",
          "label": "Submitted Assignments",
          "route": "instructor.grading.index"
        },
        {
          "key": "feedback-templates",
          "label": "Feedback Templates",
          "route": "instructor.feedback-templates.index"
        },
        {
          "key": "review",
          "label": "Academic Review Process",
          "route": "instructor.guidance"
        }
      ]
    }
  ]
}
JSON, true, 512, JSON_THROW_ON_ERROR);
