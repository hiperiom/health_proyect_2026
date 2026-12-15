SELECT 'CREATE DATABASE medicalapp_testing OWNER medicalapp'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'medicalapp_testing')\gexec
