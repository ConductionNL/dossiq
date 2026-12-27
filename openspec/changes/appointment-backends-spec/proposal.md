# Appointment backends spec names the backends Dossiq ships

The appointment-booking spec still said three backends ship, including `LocalBackend`.
`lib/Service/AppointmentBackend/` holds only JCC and Qmatic, and
`RetiredSurfacesStayGoneTest::testTheLocalAppointmentBackendIsGone` asserts the local backend is gone.
The requirement now names JCC and Qmatic, and the scenario about `LocalBackend` is retired.

Source: ConductionNL/dossiq#10488
